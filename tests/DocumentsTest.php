<?php

declare(strict_types=1);

namespace Druckling\Tests;

use PHPUnit\Framework\TestCase;
use Druckling\Exception\ApiException;
use Druckling\Exception\DocumentFailedException;
use Druckling\Exception\DrucklingException;
use Druckling\Exception\WaitTimeoutException;
use Druckling\Http\Request;
use Druckling\Http\Response;
use Druckling\Model\Document;
use Druckling\Druckling;

final class DocumentsTest extends TestCase
{
    private FakeTransport $transport;
    /** @var list<float> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->sleeps = [];
    }

    private function client(): Druckling
    {
        return new Druckling(
            apiKey: 'dr_test_123',
            baseUrl: 'https://api.example.test',
            transport: $this->transport,
            sleeper: function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        );
    }

    public function testIteratingAPageWalksEveryPage(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => [Fixtures::document(['id' => 'pdf_1']), Fixtures::document(['id' => 'pdf_2'])], 'next_cursor' => 'cur_2']);
        $this->transport->push(200, ['object' => 'list', 'data' => [Fixtures::document(['id' => 'pdf_3'])], 'next_cursor' => 'cur_3']);
        $this->transport->push(200, ['object' => 'list', 'data' => [Fixtures::document(['id' => 'pdf_4'])], 'next_cursor' => null]);

        $page = $this->client()->documents->list(limit: 2, status: 'rendered');
        self::assertCount(2, $page->data);
        self::assertSame('cur_2', $page->nextCursor);
        self::assertTrue($page->hasNextPage());
        self::assertCount(1, $this->transport->requests);

        $ids = [];
        foreach ($page as $document) {
            $ids[] = $document->id;
        }

        self::assertSame(['pdf_1', 'pdf_2', 'pdf_3', 'pdf_4'], $ids);
        self::assertSame('https://api.example.test/v1/documents?limit=2&cursor=cur_2&status=rendered', $this->transport->requests[1]->url);
        self::assertSame('https://api.example.test/v1/documents?limit=2&cursor=cur_3&status=rendered', $this->transport->requests[2]->url);
    }

    public function testIterationStopsEarlyWithoutFetchingMore(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => [Fixtures::document(['id' => 'pdf_1']), Fixtures::document(['id' => 'pdf_2'])], 'next_cursor' => 'cur_2']);

        foreach ($this->client()->documents->list() as $document) {
            self::assertSame('pdf_1', $document->id);
            break;
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testNextPageReturnsNullOnTheLastPage(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => [], 'next_cursor' => null]);

        $page = $this->client()->documents->list();

        self::assertFalse($page->hasNextPage());
        self::assertNull($page->nextPage());
        self::assertSame([], iterator_to_array($page));
    }

    public function testWaitPollsUntilRendered(): void
    {
        $this->transport->push(200, Fixtures::document(['status' => 'queued', 'url' => null]));
        $this->transport->push(200, Fixtures::document(['status' => 'rendering', 'url' => null]));
        $this->transport->push(200, Fixtures::document());

        $document = $this->client()->documents->wait('pdf_7no82AG9cHZYjpRJ', interval: 0.5);

        self::assertTrue($document->isRendered());
        self::assertCount(3, $this->transport->requests);
        self::assertSame([0.5, 0.5], $this->sleeps);
    }

    public function testWaitReturnsAFinishedDocumentWithoutRequests(): void
    {
        $document = Document::fromArray(Fixtures::document());

        self::assertSame($document, $this->client()->documents->wait($document));
        self::assertCount(0, $this->transport->requests);
    }

    public function testWaitThrowsWhenTheDocumentFails(): void
    {
        $queued = Document::fromArray(Fixtures::document(['status' => 'queued', 'url' => null]));
        $this->transport->push(200, Fixtures::document([
            'status' => 'failed',
            'url' => null,
            'error' => ['code' => 'render_failed', 'message' => 'The template could not be rendered', 'field' => null],
        ]));

        try {
            $this->client()->documents->wait($queued);
            self::fail('Expected a DocumentFailedException');
        } catch (DocumentFailedException $e) {
            self::assertSame('failed', $e->document->status);
            self::assertSame('Document pdf_7no82AG9cHZYjpRJ failed: The template could not be rendered', $e->getMessage());
        }
    }

    public function testWaitGivesUpAfterTheTimeout(): void
    {
        $this->transport->push(200, Fixtures::document(['status' => 'rendering', 'url' => null]));

        try {
            $this->client()->documents->wait('pdf_7no82AG9cHZYjpRJ', timeout: 0.0);
            self::fail('Expected a WaitTimeoutException');
        } catch (WaitTimeoutException $e) {
            self::assertSame('rendering', $e->document->status);
            self::assertSame('Document pdf_7no82AG9cHZYjpRJ is still rendering after 0 s', $e->getMessage());
        }
        self::assertSame([], $this->sleeps);
    }

    public function testDownloadFetchesTheSignedUrlWithoutTheApiKey(): void
    {
        $this->transport->pushHandler(static fn (Request $request): Response => new Response(200, ['content-type' => 'application/pdf'], '%PDF-1.7 bytes'));

        $bytes = $this->client()->documents->download(Document::fromArray(Fixtures::document()));

        self::assertSame('%PDF-1.7 bytes', $bytes);
        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://files.example.com/renders/pdf_7no82AG9cHZYjpRJ.pdf?signature=test', $request->url);
        self::assertNull($request->header('authorization'));
        self::assertSame('*/*', $request->header('accept'));
    }

    public function testDownloadByIdFetchesAFreshUrlFirst(): void
    {
        $this->transport->push(200, Fixtures::document(['url' => 'https://files.example.com/fresh.pdf']));
        $this->transport->push(200, '%PDF-fresh', ['content-type' => 'application/pdf']);

        $bytes = $this->client()->documents->download('pdf_7no82AG9cHZYjpRJ');

        self::assertSame('%PDF-fresh', $bytes);
        self::assertSame('https://api.example.test/v1/documents/pdf_7no82AG9cHZYjpRJ', $this->transport->requests[0]->url);
        self::assertSame('https://files.example.com/fresh.pdf', $this->transport->requests[1]->url);
    }

    public function testDownloadToWritesTheFile(): void
    {
        $this->transport->push(200, '%PDF-on-disk', ['content-type' => 'application/pdf']);
        $path = tempnam(sys_get_temp_dir(), 'rr');
        self::assertIsString($path);

        try {
            $this->client()->documents->downloadTo(Document::fromArray(Fixtures::document()), $path);
            self::assertSame('%PDF-on-disk', file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function testDownloadRetriesServerErrorsAndMapsFailures(): void
    {
        $this->transport->push(503, 'unavailable', ['content-type' => 'text/plain']);
        $this->transport->push(200, '%PDF', ['content-type' => 'application/pdf']);
        self::assertSame('%PDF', $this->client()->documents->download(Document::fromArray(Fixtures::document())));

        $this->transport->push(404, 'BlobNotFound', ['content-type' => 'text/plain']);
        try {
            $this->client()->documents->download(Document::fromArray(Fixtures::document()));
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(ApiException::class, $e::class);
            self::assertSame('download_failed', $e->errorCode);
            self::assertSame(404, $e->status);
            self::assertSame('Downloading the document failed with HTTP 404', $e->getMessage());
        }
    }

    public function testDownloadRefusesUnfinishedDocuments(): void
    {
        $this->expectException(DrucklingException::class);
        $this->expectExceptionMessage('Document pdf_7no82AG9cHZYjpRJ is queued; call documents->wait() before downloading it');
        $this->client()->documents->download(Document::fromArray(Fixtures::document(['status' => 'queued', 'url' => null])));
    }

    public function testDownloadRefusesExpiredDocuments(): void
    {
        $this->expectException(DocumentFailedException::class);
        $this->expectExceptionMessage('Document pdf_7no82AG9cHZYjpRJ expired');
        $this->client()->documents->download(Document::fromArray(Fixtures::document(['status' => 'expired', 'url' => null])));
    }
}
