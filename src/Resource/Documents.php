<?php

declare(strict_types=1);

namespace Druckling\Resource;

use Druckling\Exception\DocumentFailedException;
use Druckling\Exception\DrucklingException;
use Druckling\Exception\WaitTimeoutException;
use Druckling\Internal\Requester;
use Druckling\Model\CursorPage;
use Druckling\Model\DataValidation;
use Druckling\Model\Document;

final class Documents
{
    public function __construct(private readonly Requester $requester)
    {
    }

    /**
     * Renders a PDF from a published template (or the XML of an XRechnung / Peppol BIS e-invoice
     * template). Synchronous by default: the returned document is `rendered` with a signed `url`.
     * With `async: true` it comes back `queued`; use wait() or webhooks.
     *
     * @param string $template Template slug, e.g. `invoice-standard`.
     * @param array<mixed>|object $data Payload matching the template's JSON Schema.
     * @param int|string|null $version A published version number, or `latest` (the default).
     * @param string|null $language One of the template's languages, e.g. `de` (default: its default language).
     *                              Texts without a translation fall back to the default language; numbers, dates,
     *                              hyphenation and the PDF's language follow this one. A regional tag such as `de-AT`
     *                              uses `de`; a language the template doesn't have throws a ValidationException on
     *                              the `language` field.
     * @param string|null $format `pdf`, `png` or `xml`; defaults to what the template produces.
     * @param array{bucket: string}|false|null $storage `['bucket' => 'default']` (or a bucket id) also copies the file to one
     *                                                  of your own S3-compatible buckets after the render (and signing); see
     *                                                  `Document::$storage`. Null: the template's bucket rule applies, if
     *                                                  any; false skips it. An unknown or disabled bucket throws a
     *                                                  ValidationException on `storage.bucket`.
     * @param bool|array{certificate?: string}|null $sign Digitally sign the PDF (PAdES) with a certificate from
     *                              Settings › Signing: `true` uses the default one, `['certificate' => 'crt_…']`
     *                              picks one, `false` skips signing even when the template signs. Null: as the
     *                              template says.
     * @param string|null $idempotencyKey Sent as `Idempotency-Key` (default: a random one), so a 5xx, a timeout or
     *                              a lost connection is retried without rendering or counting the document twice.
     *                              For 24 hours the same request with the same key returns the first document; pass
     *                              your own (e.g. `invoice-2044`) to also cover a retry from a restarted process.
     */
    public function create(
        string $template,
        array|object $data,
        int|string|null $version = null,
        ?string $filename = null,
        bool $async = false,
        ?string $language = null,
        ?string $format = null,
        array|false|null $storage = null,
        bool|array|null $sign = null,
        ?string $idempotencyKey = null,
    ): Document {
        $body = ['template' => $template];
        if ($version !== null) {
            $body['version'] = $version;
        }
        if ($filename !== null) {
            $body['filename'] = $filename;
        }
        $body['data'] = $data === [] ? new \stdClass() : $data;
        if ($async) {
            $body['async'] = true;
        }
        if ($language !== null) {
            $body['language'] = $language;
        }
        if ($format !== null) {
            $body['format'] = $format;
        }
        if ($storage !== null) {
            $body['storage'] = $storage;
        }
        if ($sign !== null) {
            $body['sign'] = $sign;
        }

        return Document::fromArray($this->requester->request(
            'POST',
            '/documents',
            body: $body,
            idempotencyKey: $idempotencyKey ?? Requester::newIdempotencyKey(),
        ));
    }

    /**
     * Checks `$data` exactly as create() would, against the same template version, and returns every
     * problem at once (`valid`, `errors`). Nothing is rendered or stored and nothing counts toward the
     * quota. An unknown template, version or language still throws, as create() would.
     *
     * @param array<mixed>|object $data
     * @param int|string|null $version A published version number, or `latest` (the default).
     * @param string|null $language One of the template's languages.
     */
    public function validate(string $template, array|object $data, int|string|null $version = null, ?string $language = null): DataValidation
    {
        $body = ['template' => $template];
        if ($version !== null) {
            $body['version'] = $version;
        }
        $body['data'] = $data === [] ? new \stdClass() : $data;
        if ($language !== null) {
            $body['language'] = $language;
        }

        return DataValidation::fromArray($this->requester->request('POST', '/documents/validate', body: $body, retrySafe: true));
    }

    public function get(string $id): Document
    {
        return Document::fromArray($this->requester->request('GET', '/documents/' . rawurlencode($id)));
    }

    /**
     * Newest first. Iterate the returned page to walk every matching document across pages.
     *
     * @param int|null $limit Page size, 1–100.
     * @param string|null $status One of the DocumentStatus constants.
     * @param string|null $template Template slug.
     * @return CursorPage<Document>
     */
    public function list(?int $limit = null, ?string $cursor = null, ?string $status = null, ?string $template = null): CursorPage
    {
        $response = $this->requester->request('GET', '/documents', [
            'limit' => $limit,
            'cursor' => $cursor,
            'status' => $status,
            'template' => $template,
        ]);

        $documents = [];
        foreach (\is_array($response['data'] ?? null) ? $response['data'] : [] as $item) {
            if (\is_array($item)) {
                $documents[] = Document::fromArray($item);
            }
        }
        $next = $response['next_cursor'] ?? null;

        return new CursorPage(
            $documents,
            \is_string($next) ? $next : null,
            fn (string $nextCursor): CursorPage => $this->list($limit, $nextCursor, $status, $template),
        );
    }

    /**
     * Polls until the document is rendered (returned), failed or expired (DocumentFailedException),
     * or `$timeout` seconds pass (WaitTimeoutException).
     */
    public function wait(Document|string $document, float $timeout = 120.0, float $interval = 1.0): Document
    {
        $deadline = microtime(true) + $timeout;
        $current = \is_string($document) ? $this->get($document) : $document;
        while (true) {
            if ($current->isRendered()) {
                return $current;
            }
            if ($current->isFailed()) {
                throw new DocumentFailedException($current);
            }
            if (microtime(true) + $interval > $deadline) {
                throw new WaitTimeoutException($current, $timeout);
            }
            $this->requester->sleep($interval);
            $current = $this->get($current->id);
        }
    }

    /**
     * Returns the PDF's bytes. Pass an id to fetch a fresh signed URL first. The file is fetched
     * from the signed URL directly; the API key is not sent with that request.
     */
    public function download(Document|string $document): string
    {
        $current = \is_string($document) ? $this->get($document) : $document;
        if ($current->isFailed()) {
            throw new DocumentFailedException($current);
        }
        if (!$current->isRendered() || $current->url === null || $current->url === '') {
            throw new DrucklingException(sprintf('Document %s is %s; call documents->wait() before downloading it', $current->id, $current->status));
        }

        return $this->requester->download($current->url);
    }

    public function downloadTo(Document|string $document, string $path): void
    {
        $bytes = $this->download($document);
        if (@file_put_contents($path, $bytes) === false) {
            throw new DrucklingException(sprintf('Could not write the PDF to %s', $path));
        }
    }
}
