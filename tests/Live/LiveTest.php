<?php

declare(strict_types=1);

namespace Druckling\Tests\Live;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Druckling\Exception\AuthenticationException;
use Druckling\Exception\NotFoundException;
use Druckling\Exception\ValidationException;
use Druckling\Exception\WaitTimeoutException;
use Druckling\Model\WebhookEvent;
use Druckling\Druckling;

/**
 * Runs against a real Druckling deployment. Needs a full-access test key:
 * DRUCKLING_API_KEY=dr_test_… DRUCKLING_BASE_URL=http://localhost:3000 composer test:live
 */
#[Group('live')]
final class LiveTest extends TestCase
{
    private const TEMPLATE = 'invoice-standard';

    private Druckling $client;

    protected function setUp(): void
    {
        $key = getenv('DRUCKLING_API_KEY');
        if ($key === false || $key === '') {
            self::markTestSkipped('Set DRUCKLING_API_KEY (and DRUCKLING_BASE_URL) to run the live tests.');
        }
        $this->client = new Druckling(timeout: 120.0);
    }

    public function testRendersDownloadsAndListsDocuments(): void
    {
        $templates = $this->client->templates->list();
        $slugs = array_map(static fn ($template) => $template->slug, $templates->data);
        self::assertContains(self::TEMPLATE, $slugs);

        $template = $this->client->templates->get(self::TEMPLATE);
        self::assertTrue($template->isPublished());
        self::assertNotEmpty($template->sampleData);
        self::assertNotEmpty($template->jsonSchema);
        self::assertSame($template->language, $template->languages[0] ?? null);

        $document = $this->client->documents->create(self::TEMPLATE, $template->sampleData, filename: 'sdk-php-sync.pdf');
        self::assertSame('rendered', $document->status);
        self::assertTrue($document->testMode);
        self::assertSame('sdk-php-sync.pdf', $document->filename);
        self::assertNotNull($document->url);
        fwrite(STDERR, sprintf("\n[live] sync render %s: %s, %d page(s), %d bytes\n", $document->id, $document->status, $document->pages ?? 0, $document->sizeBytes ?? 0));

        $pdf = $this->client->documents->download($document);
        self::assertStringStartsWith('%PDF', $pdf);
        self::assertSame($document->sizeBytes, \strlen($pdf));
        fwrite(STDERR, sprintf("[live] downloaded %d bytes, header %s\n", \strlen($pdf), substr($pdf, 0, 8)));

        $byId = $this->client->documents->download($document->id);
        self::assertSame(\strlen($pdf), \strlen($byId));

        $second = $this->client->documents->create(self::TEMPLATE, $template->sampleData, version: $template->latestVersion, filename: 'sdk-php-second.pdf');
        self::assertSame($template->latestVersion, $second->version);

        $page = $this->client->documents->list(limit: 1, status: 'rendered', template: self::TEMPLATE);
        self::assertCount(1, $page->data);
        self::assertTrue($page->hasNextPage());
        $found = [];
        foreach ($page as $item) {
            $found[] = $item->id;
            if (\count($found) >= 3) {
                break;
            }
        }
        self::assertSame($second->id, $found[0]);
        self::assertContains($document->id, $found);
        fwrite(STDERR, sprintf("[live] paginated list (limit 1): %s\n", implode(', ', $found)));
    }

    public function testRendersAsynchronously(): void
    {
        $sample = $this->client->templates->get(self::TEMPLATE)->sampleData;
        $queued = $this->client->documents->create(self::TEMPLATE, $sample, version: 'latest', filename: 'sdk-php-async.pdf', async: true);
        self::assertSame('queued', $queued->status);
        self::assertNull($queued->url);
        fwrite(STDERR, sprintf("\n[live] async render %s: %s\n", $queued->id, $queued->status));

        $local = \in_array(parse_url($this->client->baseUrl(), PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
        try {
            $finished = $this->client->documents->wait($queued, timeout: $local ? 20.0 : 120.0, interval: 2.0);
        } catch (WaitTimeoutException $e) {
            fwrite(STDERR, sprintf("[live] wait() gave up: %s\n", $e->getMessage()));
            if ($local) {
                self::markTestSkipped('Async renders need the Vercel Queues consumer, which `next dev` does not run; wait() timed out as expected.');
            }
            throw $e;
        }
        self::assertSame('rendered', $finished->status);
        self::assertStringStartsWith('%PDF', $this->client->documents->download($finished->id));
        fwrite(STDERR, sprintf("[live] waited for %s: %s\n", $finished->id, $finished->status));
    }

    public function testManagesWebhookEndpoints(): void
    {
        $created = $this->client->webhookEndpoints->create('https://example.com/druckling-sdk-test', [WebhookEvent::DOCUMENT_RENDERED], 'Druckling PHP SDK test');
        try {
            self::assertStringStartsWith('whsec_', $created->secret);
            self::assertSame(['document.rendered'], $created->events);
            self::assertTrue($created->testMode);
            fwrite(STDERR, sprintf("\n[live] created webhook endpoint %s (%s)\n", $created->id, $created->url));

            self::assertSame($created->id, $this->client->webhookEndpoints->get($created->id)->id);
            $ids = array_map(static fn ($endpoint) => $endpoint->id, $this->client->webhookEndpoints->list()->data);
            self::assertContains($created->id, $ids);
        } finally {
            $deleted = $this->client->webhookEndpoints->delete($created->id);
        }
        self::assertTrue($deleted->deleted);
        fwrite(STDERR, sprintf("[live] deleted webhook endpoint %s\n", $deleted->id));

        $this->expectException(NotFoundException::class);
        $this->client->webhookEndpoints->get($created->id);
    }

    public function testReportsInvalidDataWithFieldErrors(): void
    {
        try {
            $this->client->documents->create(template: self::TEMPLATE, data: []);
            self::fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $fields = array_map(static fn ($error) => $error->field, $e->errors);
            fwrite(STDERR, sprintf("\n[live] 422 %s: %s (fields: %s; document %s)\n", $e->errorCode, $e->getMessage(), implode(', ', $fields), $e->documentId));
            self::assertSame(422, $e->status);
            self::assertSame('schema_validation_failed', $e->errorCode);
            self::assertNotNull($e->documentId);
            self::assertContains('invoice', $fields);
        }

        try {
            $this->client->documents->create(template: self::TEMPLATE, data: ['customer' => new \stdClass()]);
            self::fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $fields = array_map(static fn ($error) => $error->field, $e->errors);
            fwrite(STDERR, sprintf("[live] 422 %s: %s (fields: %s)\n", $e->errorCode, $e->getMessage(), implode(', ', $fields)));
            self::assertContains('customer.name', $fields);
            self::assertSame(['missing required field customer.name'], $e->messagesByField()['customer.name']);
        }
    }

    public function testRejectsAnInvalidKey(): void
    {
        $client = new Druckling(apiKey: 'dr_test_invalid', maxRetries: 0);
        try {
            $client->templates->list();
            self::fail('Expected an AuthenticationException');
        } catch (AuthenticationException $e) {
            self::assertSame(401, $e->status);
            fwrite(STDERR, sprintf("\n[live] 401 %s: %s\n", $e->errorCode, $e->getMessage()));
        }
    }
}
