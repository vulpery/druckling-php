<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

final class Document
{
    /**
     * @param string $status One of the DocumentStatus constants.
     * @param string $template Template slug, e.g. `invoice-standard`.
     * @param string|null $url Signed download URL while the document is retained.
     * @param string|null $language Language the document was rendered in (one of the template's languages);
     *                              null for documents rendered before templates had languages.
     * @param string $format `pdf`, `png`, or `xml` for XRechnung and Peppol BIS e-invoices.
     * @param string $contentType `application/pdf`, `image/png` or `application/xml`.
     * @param DocumentStorage|null $storage Set when the document is also copied to your own bucket.
     * @param array<mixed> $raw The document exactly as the API returned it.
     * @param array<mixed>|null $signature The digital signature (PAdES) Druckling applied, as returned by the API:
     *                              `certificate`, `certificate_name`, `subject`, `level` (`B-B` or `B-T`),
     *                              `signed_at` and `test_certificate`; null when the PDF isn't signed.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $object,
        public readonly string $status,
        public readonly string $template,
        public readonly ?int $version,
        public readonly string $filename,
        public readonly ?int $pages,
        public readonly ?int $sizeBytes,
        public readonly ?string $url,
        public readonly ?\DateTimeImmutable $expiresAt,
        public readonly ?DocumentError $error,
        public readonly ?EInvoice $einvoice,
        public readonly ?string $language,
        public readonly bool $testMode,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array $raw = [],
        public readonly string $format = 'pdf',
        public readonly string $contentType = 'application/pdf',
        public readonly ?DocumentStorage $storage = null,
        public readonly ?array $signature = null,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'document');
        $error = $f->nullableArray('error');
        $einvoice = $f->nullableArray('einvoice');
        $storage = $f->nullableArray('storage');

        return new self(
            id: $f->string('id'),
            object: $f->string('object'),
            status: $f->string('status'),
            template: $f->string('template'),
            version: $f->nullableInt('version'),
            filename: $f->string('filename'),
            pages: $f->nullableInt('pages'),
            sizeBytes: $f->nullableInt('size_bytes'),
            url: $f->nullableString('url'),
            expiresAt: $f->nullableDateTime('expires_at'),
            error: $error === null ? null : DocumentError::fromArray($error),
            einvoice: $einvoice === null ? null : EInvoice::fromArray($einvoice),
            language: $f->nullableString('language'),
            testMode: $f->bool('test_mode'),
            createdAt: $f->dateTime('created_at'),
            raw: $data,
            format: $f->nullableString('format') ?? 'pdf',
            contentType: $f->nullableString('content_type') ?? 'application/pdf',
            storage: $storage === null ? null : DocumentStorage::fromArray($storage),
            signature: $f->nullableArray('signature'),
        );
    }

    public function isRendered(): bool
    {
        return $this->status === DocumentStatus::RENDERED;
    }

    public function isFailed(): bool
    {
        return $this->status === DocumentStatus::FAILED || $this->status === DocumentStatus::EXPIRED;
    }

    /**
     * Rendered, failed or expired: the status won't change any more.
     */
    public function isFinal(): bool
    {
        return $this->isRendered() || $this->isFailed();
    }
}
