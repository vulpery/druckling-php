<?php

declare(strict_types=1);

namespace Druckling\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Druckling\Exception\ApiException;
use Druckling\Exception\AuthenticationException;
use Druckling\Exception\ConflictException;
use Druckling\Exception\ConnectionException;
use Druckling\Exception\NotFoundException;
use Druckling\Exception\PermissionDeniedException;
use Druckling\Exception\QuotaExceededException;
use Druckling\Exception\RateLimitException;
use Druckling\Exception\DrucklingException;
use Druckling\Exception\RenderException;
use Druckling\Exception\ServerException;
use Druckling\Exception\TimeoutException;
use Druckling\Exception\ValidationException;
use Druckling\Druckling;

final class ClientTest extends TestCase
{
    private FakeTransport $transport;
    /** @var list<float> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->sleeps = [];
    }

    private function client(string $baseUrl = 'https://api.example.test', int $maxRetries = 2): Druckling
    {
        return new Druckling(
            apiKey: 'dr_test_123',
            baseUrl: $baseUrl,
            maxRetries: $maxRetries,
            transport: $this->transport,
            sleeper: function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        );
    }

    public function testSendsTheKeyAsBearerTokenWithUserAgent(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => [Fixtures::template()]]);

        $templates = $this->client()->templates->list();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.example.test/v1/templates', $request->url);
        self::assertSame('Bearer dr_test_123', $request->header('authorization'));
        self::assertSame('application/json', $request->header('accept'));
        self::assertMatchesRegularExpression('#^druckling-php/' . preg_quote(Druckling::VERSION, '#') . ' \(php \d+\.\d+\)$#', (string) $request->header('user-agent'));
        self::assertNull($request->header('content-type'));
        self::assertNull($request->body);
        self::assertSame(60.0, $request->timeout);
        self::assertCount(1, $templates);
        self::assertSame('invoice-standard', $templates->data[0]->slug);
        self::assertTrue($templates->data[0]->isPublished());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function baseUrls(): iterable
    {
        yield 'plain' => ['https://druckling.example.com', 'https://druckling.example.com'];
        yield 'trailing slash' => ['https://druckling.example.com/', 'https://druckling.example.com'];
        yield 'with /v1' => ['https://druckling.example.com/v1', 'https://druckling.example.com'];
        yield 'with /v1/' => ['https://druckling.example.com/v1/', 'https://druckling.example.com'];
        yield 'local with port' => ['http://localhost:3204', 'http://localhost:3204'];
        yield 'sub path' => ['https://example.com/druckling/', 'https://example.com/druckling'];
    }

    #[DataProvider('baseUrls')]
    public function testNormalisesTheBaseUrl(string $given, string $expected): void
    {
        $this->transport->push(200, Fixtures::document());

        $client = $this->client($given);
        $client->documents->get('pdf_1');

        self::assertSame($expected, $client->baseUrl());
        self::assertSame($expected . '/v1/documents/pdf_1', $this->transport->lastRequest()->url);
    }

    public function testDefaultsToTheHostedBaseUrl(): void
    {
        $client = new Druckling(apiKey: 'dr_live_abc', transport: $this->transport);
        self::assertSame('https://druckling.app', $client->baseUrl());
        self::assertFalse($client->isTestMode());
    }

    public function testReadsTheApiKeyAndBaseUrlFromTheEnvironment(): void
    {
        putenv('DRUCKLING_API_KEY=dr_test_from_env');
        putenv('DRUCKLING_BASE_URL=https://env.example.test/v1');
        try {
            $this->transport->push(200, ['object' => 'list', 'data' => []]);
            $client = new Druckling(transport: $this->transport);
            $client->templates->list();

            self::assertTrue($client->isTestMode());
            self::assertSame('https://env.example.test/v1/templates', $this->transport->lastRequest()->url);
            self::assertSame('Bearer dr_test_from_env', $this->transport->lastRequest()->header('Authorization'));
        } finally {
            putenv('DRUCKLING_API_KEY');
            putenv('DRUCKLING_BASE_URL');
        }
    }

    public function testRequiresAnApiKey(): void
    {
        putenv('DRUCKLING_API_KEY');
        unset($_ENV['DRUCKLING_API_KEY'], $_SERVER['DRUCKLING_API_KEY']);

        $this->expectException(DrucklingException::class);
        $this->expectExceptionMessage('Missing Druckling API key');
        new Druckling(transport: $this->transport);
    }

    public function testRejectsAnInvalidBaseUrl(): void
    {
        $this->expectException(DrucklingException::class);
        new Druckling(apiKey: 'dr_test_1', baseUrl: 'druckling.app', transport: $this->transport);
    }

    public function testDefaultHeadersCannotReplaceTheApiKey(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => []]);
        $client = new Druckling(apiKey: 'dr_test_1', transport: $this->transport, defaultHeaders: ['X-Trace' => 'abc', 'authorization' => 'Bearer other', 'user-agent' => 'my-app/1.0']);
        $client->templates->list();

        $request = $this->transport->lastRequest();
        self::assertSame('abc', $request->header('x-trace'));
        self::assertSame('Bearer dr_test_1', $request->header('Authorization'));
        self::assertSame('my-app/1.0', $request->header('User-Agent'));
    }

    public function testWithOptionsReturnsAConfiguredCopy(): void
    {
        $this->transport->push(503, ['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'down']);
        $client = $this->client();
        $copy = $client->withOptions(timeout: 5.0, maxRetries: 0);

        self::assertNotSame($client, $copy);
        try {
            $copy->documents->get('pdf_1');
            self::fail('Expected a ServerException');
        } catch (ServerException) {
        }
        self::assertSame(5.0, $this->transport->lastRequest()->timeout);
        self::assertCount(1, $this->transport->requests);
    }

    public function testEncodesTheDocumentRequestBody(): void
    {
        $this->transport->push(200, Fixtures::document());

        $document = $this->client()->documents->create(
            template: 'invoice-standard',
            data: ['customer' => ['name' => 'Northwind Ltd.'], 'line_items' => [], 'total' => 10.0, 'note' => 'Grüße / ü'],
            version: 3,
            filename: 'INV-2041.pdf',
        );

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.example.test/v1/documents', $request->url);
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame(
            '{"template":"invoice-standard","version":3,"filename":"INV-2041.pdf","data":{"customer":{"name":"Northwind Ltd."},"line_items":[],"total":10.0,"note":"Grüße / ü"}}',
            $request->body,
        );
        self::assertSame('pdf_7no82AG9cHZYjpRJ', $document->id);
        self::assertSame('rendered', $document->status);
        self::assertSame(1, $document->version);
        self::assertSame(1, $document->pages);
        self::assertSame(36033, $document->sizeBytes);
        self::assertTrue($document->testMode);
        self::assertSame('2026-10-25T23:12:36.424+00:00', $document->createdAt->format('Y-m-d\TH:i:s.vP'));
        self::assertNotNull($document->expiresAt);
        self::assertSame('INV-2041.pdf', $document->raw['filename']);
    }

    public function testOmitsUnsetOptionsAndSendsEmptyDataAsAnObject(): void
    {
        $this->transport->push(200, Fixtures::document(['status' => 'queued', 'url' => null, 'pages' => null, 'size_bytes' => null, 'expires_at' => null]));

        $document = $this->client()->documents->create('invoice-standard', [], async: true);

        self::assertSame('{"template":"invoice-standard","data":{},"async":true}', $this->transport->lastRequest()->body);
        self::assertSame('queued', $document->status);
        self::assertFalse($document->isFinal());
        self::assertNull($document->url);
    }

    public function testSendsVersionLatestAndObjectData(): void
    {
        $this->transport->push(200, Fixtures::document());

        $this->client()->documents->create('invoice-standard', (object) ['meta' => new \stdClass()], version: 'latest');

        self::assertSame('{"template":"invoice-standard","version":"latest","data":{"meta":{}}}', $this->transport->lastRequest()->body);
    }

    public function testStartsATrialWithoutAKey(): void
    {
        $this->transport->push(201, [
            'object' => 'trial_key',
            'key' => 'dr_test_trial',
            'workspace' => 'org_1',
            'mode' => 'test',
            'permission' => 'full',
            'expires_at' => '2026-12-14T12:00:00.000Z',
            'document_limit' => 100,
            'watermark' => 'Druckling trial',
            'claim' => ['email' => 'ada@example.com', 'email_sent' => true, 'expires_in_days' => 30],
            'mcp_url' => 'https://api.example.test/api/mcp',
        ]);

        $trial = Druckling::startTrial('ada@example.com', baseUrl: 'https://api.example.test', transport: $this->transport);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.example.test/v1/trial_keys', $request->url);
        self::assertSame('{"email":"ada@example.com"}', $request->body);
        self::assertNull($request->header('Authorization'));
        self::assertSame('dr_test_trial', $trial->key);
        self::assertSame(100, $trial->documentLimit);
        self::assertTrue($trial->claimEmailSent);
        self::assertSame('2026-12-14', $trial->expiresAt->format('Y-m-d'));
    }

    public function testDoesNotRetryARefusedTrial(): void
    {
        $this->transport->push(429, ['code' => 'TOO_MANY_REQUESTS', 'message' => 'Too many trials', 'data' => ['code' => 'rate_limited']]);

        try {
            Druckling::startTrial('ada@example.com', baseUrl: 'https://api.example.test', transport: $this->transport);
            self::fail('expected an exception');
        } catch (ApiException $e) {
            self::assertSame(429, $e->status);
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testValidatesDataAndRetriesAServerError(): void
    {
        $this->transport->push(503, ['message' => 'down']);
        $this->transport->push(200, [
            'object' => 'data_validation',
            'valid' => false,
            'template' => 'rechnung-bund',
            'version' => 2,
            'error_count' => 1,
            'errors' => [['field' => 'invoice.buyer_reference', 'message' => 'Buyer reference is required (BR-DE-15)', 'code' => 'validation_failed', 'rule' => 'BR-DE-15']],
        ]);

        $result = $this->client()->documents->validate('rechnung-bund', ['invoice' => ['number' => 'RE-1']], language: 'de');

        self::assertCount(2, $this->transport->requests);
        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.example.test/v1/documents/validate', $request->url);
        self::assertSame('{"template":"rechnung-bund","data":{"invoice":{"number":"RE-1"}},"language":"de"}', $request->body);
        self::assertArrayNotHasKey('Idempotency-Key', $request->headers);
        self::assertFalse($result->valid);
        self::assertSame(2, $result->version);
        self::assertSame(1, $result->errorCount);
        self::assertSame('invoice.buyer_reference', $result->errors[0]->field);
        self::assertSame('BR-DE-15', $result->errors[0]->rule);
    }

    public function testSendsTheLanguageAndParsesItBack(): void
    {
        $this->transport->push(200, Fixtures::document(['language' => 'de']));
        $this->transport->push(200, Fixtures::document(['language' => null]));

        $german = $this->client()->documents->create('invoice-standard', ['a' => 1], language: 'de');
        $legacy = $this->client()->documents->get('pdf_7no82AG9cHZYjpRJ');

        self::assertSame('{"template":"invoice-standard","data":{"a":1},"language":"de"}', $this->transport->requests[0]->body);
        self::assertSame('de', $german->language);
        self::assertNull($legacy->language);
    }

    public function testRejectsAnUnknownLanguageOnTheLanguageField(): void
    {
        $this->transport->push(422, [
            'defined' => false,
            'code' => 'UNPROCESSABLE_CONTENT',
            'status' => 422,
            'message' => 'This template has no language "es".',
            'data' => ['code' => 'validation_failed', 'field' => 'language'],
        ]);

        try {
            $this->client()->documents->create('invoice-standard', ['a' => 1], language: 'es');
            self::fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertSame('validation_failed', $e->errorCode);
            self::assertSame('language', $e->field);
        }
    }

    public function testParsesEInvoiceAndErrorDetails(): void
    {
        $this->transport->push(200, Fixtures::document([
            'status' => 'failed',
            'url' => null,
            'error' => ['code' => 'render_failed', 'message' => 'Typst failed', 'field' => null],
            'einvoice' => ['format' => 'factur-x', 'profile' => 'EN 16931', 'attachment' => 'factur-x.xml'],
        ]));

        $document = $this->client()->documents->get('pdf_1');

        self::assertTrue($document->isFailed());
        self::assertNotNull($document->error);
        self::assertSame('render_failed', $document->error->code);
        self::assertSame('Typst failed', $document->error->message);
        self::assertNull($document->error->field);
        self::assertNotNull($document->einvoice);
        self::assertSame('factur-x', $document->einvoice->format);
        self::assertSame('EN 16931', $document->einvoice->profile);
        self::assertSame('factur-x.xml', $document->einvoice->attachment);
    }

    public function testSendsTheFormatAndParsesXmlEInvoices(): void
    {
        $this->transport->push(200, Fixtures::document([
            'filename' => 'RE-2026-0043.xml',
            'format' => 'xml',
            'content_type' => 'application/xml',
            'pages' => null,
            'einvoice' => [
                'format' => 'xrechnung',
                'syntax' => 'ubl',
                'profile' => 'XRechnung 3.0',
                'customization_id' => 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0',
                'attachment' => null,
            ],
        ]));

        $document = $this->client()->documents->create('rechnung-bund', ['invoice' => []], format: 'xml');

        self::assertSame('{"template":"rechnung-bund","data":{"invoice":[]},"format":"xml"}', $this->transport->lastRequest()->body);
        self::assertSame('xml', $document->format);
        self::assertSame('application/xml', $document->contentType);
        self::assertNotNull($document->einvoice);
        self::assertSame('xrechnung', $document->einvoice->format);
        self::assertSame('ubl', $document->einvoice->syntax);
        self::assertNull($document->einvoice->attachment);
    }

    public function testEncodesListQueriesAndPathIds(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => [], 'next_cursor' => null]);
        $this->transport->push(200, Fixtures::document());

        $client = $this->client();
        $client->documents->list(limit: 50, status: 'rendered', template: 'invoice standard');
        self::assertSame('https://api.example.test/v1/documents?limit=50&status=rendered&template=invoice%20standard', $this->transport->lastRequest()->url);

        $client->documents->get('pdf/../x?y');
        self::assertSame('https://api.example.test/v1/documents/pdf%2F..%2Fx%3Fy', $this->transport->lastRequest()->url);
    }

    public function testThrowsValidationExceptionWithFieldErrors(): void
    {
        $this->transport->push(422, [
            'defined' => false,
            'code' => 'UNPROCESSABLE_CONTENT',
            'status' => 422,
            'message' => 'Required field invoice was missing from the request payload',
            'data' => [
                'code' => 'schema_validation_failed',
                'field' => 'invoice',
                'documentId' => 'pdf_MTY7ppDUxyFwDxXS',
                'errors' => [
                    ['field' => 'invoice', 'message' => 'missing required field invoice'],
                    ['field' => 'customer.name', 'message' => 'missing required field customer.name'],
                    ['field' => 'invoice.buyer.vat_id', 'message' => 'VAT id required (BR-CO-26)', 'rule' => 'BR-CO-26'],
                ],
            ],
        ], ['x-vercel-id' => 'fra1::abc-123']);

        try {
            $this->client()->documents->create('invoice-standard', ['customer' => []]);
            self::fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status);
            self::assertSame(422, $e->getCode());
            self::assertSame('schema_validation_failed', $e->errorCode);
            self::assertSame('Required field invoice was missing from the request payload', $e->getMessage());
            self::assertSame('invoice', $e->field);
            self::assertSame('pdf_MTY7ppDUxyFwDxXS', $e->documentId);
            self::assertSame('fra1::abc-123', $e->requestId);
            self::assertCount(3, $e->errors);
            self::assertSame('customer.name', $e->errors[1]->field);
            self::assertSame('missing required field customer.name', $e->errors[1]->message);
            self::assertNull($e->errors[1]->rule);
            self::assertSame('BR-CO-26', $e->errors[2]->rule);
            self::assertSame(['missing required field customer.name'], $e->messagesByField()['customer.name']);
            self::assertIsArray($e->body);
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testMapsRequestValidationIssuesToFieldErrors(): void
    {
        $this->transport->push(400, [
            'defined' => false,
            'code' => 'BAD_REQUEST',
            'status' => 400,
            'message' => 'Input validation failed',
            'data' => ['issues' => [
                ['expected' => 'string', 'code' => 'invalid_type', 'path' => ['template'], 'message' => 'Invalid input: expected string, received undefined'],
                ['code' => 'too_big', 'path' => ['events', 0], 'message' => 'Too big'],
            ]],
        ]);

        try {
            $this->client()->webhookEndpoints->create('https://example.com/hook', ['document.rendered']);
            self::fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(400, $e->status);
            self::assertSame('bad_request', $e->errorCode);
            self::assertSame('template', $e->errors[0]->field);
            self::assertSame('events.0', $e->errors[1]->field);
            self::assertNull($e->field);
        }
    }

    /**
     * @return iterable<string, array{int, array<mixed>|string, class-string<ApiException>, string}>
     */
    public static function errorResponses(): iterable
    {
        yield '401' => [401, ['code' => 'UNAUTHORIZED', 'status' => 401, 'message' => 'Invalid or revoked API key', 'data' => ['code' => 'unauthorized', 'field' => null]], AuthenticationException::class, 'unauthorized'];
        yield '403' => [403, ['code' => 'FORBIDDEN', 'message' => 'This API key does not have the webhooks:manage permission', 'data' => ['code' => 'forbidden', 'field' => null]], PermissionDeniedException::class, 'forbidden'];
        yield '404' => [404, ['code' => 'NOT_FOUND', 'message' => 'Document pdf_nope was not found', 'data' => ['code' => 'not_found', 'field' => null]], NotFoundException::class, 'not_found'];
        yield '404 without data' => [404, ['code' => 'NOT_FOUND', 'message' => 'Unknown endpoint'], NotFoundException::class, 'not_found'];
        yield '409 invalid state' => [409, ['code' => 'CONFLICT', 'message' => 'Enable the endpoint first', 'data' => ['code' => 'invalid_state']], ConflictException::class, 'invalid_state'];
        yield '422 business rule' => [422, ['code' => 'UNPROCESSABLE_CONTENT', 'message' => 'BR-CO-25', 'data' => ['code' => 'validation_failed', 'field' => 'invoice.due_date']], ValidationException::class, 'validation_failed'];
        yield '422 render failed' => [422, ['code' => 'UNPROCESSABLE_CONTENT', 'message' => 'The template could not be rendered', 'data' => ['code' => 'render_failed']], RenderException::class, 'render_failed'];
        yield '504 render timeout' => [504, ['code' => 'GATEWAY_TIMEOUT', 'message' => 'Rendering took too long', 'data' => ['code' => 'render_timeout']], RenderException::class, 'render_timeout'];
        yield '429 quota' => [429, ['code' => 'QUOTA_EXCEEDED', 'message' => 'Monthly limit reached', 'data' => ['code' => 'quota_exceeded']], QuotaExceededException::class, 'quota_exceeded'];
        yield '413' => [413, ['code' => 'PAYLOAD_TOO_LARGE', 'message' => 'Too large', 'data' => ['code' => 'payload_too_large']], ApiException::class, 'payload_too_large'];
        yield '500 html' => [500, '<html>Internal error</html>', ServerException::class, 'unknown'];
    }

    /**
     * @param array<mixed>|string $body
     * @param class-string<ApiException> $class
     */
    #[DataProvider('errorResponses')]
    public function testMapsErrorResponses(int $status, array|string $body, string $class, string $code): void
    {
        $this->transport->push($status, $body);

        try {
            $this->client(maxRetries: 0)->documents->create('invoice-standard', ['a' => 1]);
            self::fail('Expected ' . $class);
        } catch (ApiException $e) {
            self::assertSame($class, $e::class);
            self::assertSame($status, $e->status);
            self::assertSame($code, $e->errorCode);
            if (\is_string($body)) {
                self::assertSame('Druckling API responded with HTTP 500', $e->getMessage());
                self::assertSame($body, $e->body);
            } else {
                self::assertSame($body['message'], $e->getMessage());
            }
        }
    }

    public function testQuotaExceededIsARateLimitButIsNotRetried(): void
    {
        $this->transport->push(429, ['code' => 'QUOTA_EXCEEDED', 'message' => 'Monthly limit reached', 'data' => ['code' => 'quota_exceeded']]);

        try {
            $this->client()->documents->create('invoice-standard', ['a' => 1]);
            self::fail('Expected a QuotaExceededException');
        } catch (RateLimitException $e) {
            self::assertInstanceOf(QuotaExceededException::class, $e);
        }
        self::assertCount(1, $this->transport->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testRetriesRateLimitsEvenForPosts(): void
    {
        $this->transport->push(429, ['code' => 'TOO_MANY_REQUESTS', 'message' => 'Too many requests for this API key', 'data' => ['code' => 'rate_limited']]);
        $this->transport->push(200, Fixtures::document());

        $document = $this->client()->documents->create('invoice-standard', ['a' => 1]);

        self::assertSame('pdf_7no82AG9cHZYjpRJ', $document->id);
        self::assertCount(2, $this->transport->requests);
        self::assertCount(1, $this->sleeps);
        self::assertGreaterThanOrEqual(0.375, $this->sleeps[0]);
        self::assertLessThanOrEqual(0.5, $this->sleeps[0]);
    }

    public function testHonoursRetryAfter(): void
    {
        $this->transport->push(429, ['code' => 'TOO_MANY_REQUESTS', 'message' => 'Slow down', 'data' => ['code' => 'rate_limited']], ['Retry-After' => '7']);
        $this->transport->push(200, ['object' => 'list', 'data' => []]);

        $this->client()->templates->list();

        self::assertSame([7.0], $this->sleeps);
    }

    public function testHonoursRetryAfterAsAnHttpDate(): void
    {
        $this->transport->push(503, ['message' => 'down'], ['retry-after' => gmdate('D, d M Y H:i:s \G\M\T', time() + 30)]);
        $this->transport->push(200, ['object' => 'list', 'data' => []]);

        $this->client()->templates->list();

        self::assertCount(1, $this->sleeps);
        self::assertGreaterThan(25.0, $this->sleeps[0]);
        self::assertLessThanOrEqual(30.0, $this->sleeps[0]);
    }

    public function testDoesNotRetryWhenRetryAfterIsTooLong(): void
    {
        $this->transport->push(429, ['code' => 'TOO_MANY_REQUESTS', 'message' => 'Slow down', 'data' => ['code' => 'rate_limited']], ['retry-after' => '3600']);

        try {
            $this->client()->templates->list();
            self::fail('Expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(3600.0, $e->retryAfter);
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testRetriesServerErrorsOnGetsWithBackoff(): void
    {
        $this->transport->push(503, ['message' => 'Service unavailable']);
        $this->transport->push(502, 'Bad gateway');
        $this->transport->push(200, Fixtures::document());

        $document = $this->client()->documents->get('pdf_7no82AG9cHZYjpRJ');

        self::assertSame('pdf_7no82AG9cHZYjpRJ', $document->id);
        self::assertCount(3, $this->transport->requests);
        self::assertCount(2, $this->sleeps);
        self::assertGreaterThanOrEqual(0.375, $this->sleeps[0]);
        self::assertLessThanOrEqual(0.5, $this->sleeps[0]);
        self::assertGreaterThanOrEqual(0.75, $this->sleeps[1]);
        self::assertLessThanOrEqual(1.0, $this->sleeps[1]);
    }

    public function testRetriesDeletes(): void
    {
        $this->transport->push(500, ['message' => 'oops']);
        $this->transport->push(200, ['id' => 'whe_1', 'object' => 'webhook_endpoint', 'deleted' => true]);

        $deleted = $this->client()->webhookEndpoints->delete('whe_1');

        self::assertTrue($deleted->deleted);
        self::assertSame('DELETE', $this->transport->lastRequest()->method);
        self::assertCount(2, $this->transport->requests);
    }

    public function testRetriesDocumentCreationWithTheSameIdempotencyKey(): void
    {
        $this->transport->push(503, ['message' => 'Service unavailable']);
        $this->transport->pushException(new ConnectionException('connection reset'));
        $this->transport->push(200, Fixtures::document());

        $this->client()->documents->create('invoice-standard', ['a' => 1]);

        $keys = array_map(static fn ($r) => $r->headers['Idempotency-Key'] ?? null, $this->transport->requests);
        self::assertCount(3, $keys);
        self::assertCount(1, array_unique($keys));
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $keys[0]);
        self::assertCount(2, $this->sleeps);
    }

    public function testUsesANewKeyPerCallOrTheCallersOwn(): void
    {
        $this->transport->push(200, Fixtures::document())->push(200, Fixtures::document())->push(200, Fixtures::document());
        $client = $this->client();
        $client->documents->create('invoice-standard', ['a' => 1]);
        $client->documents->create('invoice-standard', ['a' => 1]);
        $client->documents->create('invoice-standard', ['a' => 1], idempotencyKey: 'invoice-2044');

        $keys = array_map(static fn ($r) => $r->headers['Idempotency-Key'] ?? null, $this->transport->requests);
        self::assertNotSame($keys[0], $keys[1]);
        self::assertSame('invoice-2044', $keys[2]);
    }

    public function testRetriesTheConflictOfAFirstAttemptStillRendering(): void
    {
        $this->transport->push(409, ['code' => 'CONFLICT', 'message' => 'Still rendering', 'data' => ['code' => 'conflict', 'field' => 'idempotency_key']]);
        $this->transport->push(200, Fixtures::document());

        $this->client()->documents->create('invoice-standard', ['a' => 1]);

        self::assertCount(2, $this->transport->requests);
    }

    public function testSendsEventsWithAKeyAndRetriesThem(): void
    {
        $this->transport->push(502, ['message' => 'Bad gateway']);
        $this->transport->push(200, ['id' => 'evt_1', 'object' => 'event', 'type' => 'order.paid', 'idempotency_key' => 'k', 'duplicate' => false, 'runs' => [], 'test_mode' => true, 'created_at' => '2026-12-07T09:00:00Z']);

        $this->client()->events->send('order.paid');

        /** @var list<array{idempotency_key: string}> $bodies */
        $bodies = array_map(static fn ($r) => json_decode((string) $r->body, true), $this->transport->requests);
        self::assertCount(2, $bodies);
        self::assertNotEmpty($bodies[0]['idempotency_key']);
        self::assertSame($bodies[0]['idempotency_key'], $bodies[1]['idempotency_key']);
    }

    public function testDoesNotRetryServerErrorsOnOtherPosts(): void
    {
        $this->transport->push(503, ['message' => 'Service unavailable']);

        $this->expectException(ServerException::class);
        try {
            $this->client()->webhookEndpoints->create('https://example.com/hook', ['document.rendered']);
        } finally {
            self::assertCount(1, $this->transport->requests);
            self::assertArrayNotHasKey('Idempotency-Key', $this->transport->requests[0]->headers);
            self::assertSame([], $this->sleeps);
        }
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $this->transport->push(500, ['message' => 'one'])->push(500, ['message' => 'two'])->push(500, ['message' => 'three']);

        try {
            $this->client()->templates->list();
            self::fail('Expected a ServerException');
        } catch (ServerException $e) {
            self::assertSame('three', $e->getMessage());
        }
        self::assertCount(3, $this->transport->requests);
        self::assertCount(2, $this->sleeps);
        self::assertSame(0, $this->transport->pending());
    }

    public function testRetriesConnectionErrorsOnGetsOnly(): void
    {
        $this->transport->pushException(new TimeoutException('timed out'));
        $this->transport->push(200, ['object' => 'list', 'data' => []]);
        $this->client()->templates->list();
        self::assertCount(2, $this->transport->requests);

        $this->transport->pushException(new ConnectionException('connection reset'));
        $this->expectException(ConnectionException::class);
        $this->client()->webhookEndpoints->create('https://example.com/hook', ['document.rendered']);
    }

    public function testRejectsResponsesThatAreNotJson(): void
    {
        $this->transport->push(200, 'not json');

        try {
            $this->client()->templates->list();
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(ApiException::class, $e::class);
            self::assertSame('invalid_response', $e->errorCode);
            self::assertSame('not json', $e->body);
        }
    }

    public function testParsesTemplateDetail(): void
    {
        $this->transport->push(200, Fixtures::template([
            'json_schema' => ['type' => 'object', 'required' => ['invoice']],
            'sample_data' => ['invoice' => ['number' => 'INV-2041']],
        ]));

        $template = $this->client()->templates->get('invoice-standard');

        self::assertSame('https://api.example.test/v1/templates/invoice-standard', $this->transport->lastRequest()->url);
        self::assertSame(['invoice' => ['number' => 'INV-2041']], $template->sampleData);
        self::assertSame('object', $template->jsonSchema['type']);
        self::assertSame(['invoice.number', 'customer.name', 'line_items[].description'], $template->requiredFields);
        self::assertSame('en', $template->language);
        self::assertSame(['en', 'de'], $template->languages);
        self::assertSame(1, $template->latestVersion);
    }

    public function testManagesWebhookEndpoints(): void
    {
        $this->transport->push(201, Fixtures::webhookEndpoint(['secret' => 'whsec_abc', 'description' => 'Invoices']));
        $this->transport->push(200, ['object' => 'list', 'data' => [Fixtures::webhookEndpoint()]]);
        $this->transport->push(200, Fixtures::webhookEndpoint());

        $client = $this->client();
        $created = $client->webhookEndpoints->create('https://example.com/hooks/druckling', ['document.rendered'], 'Invoices');
        self::assertSame('{"url":"https://example.com/hooks/druckling","events":["document.rendered"],"description":"Invoices"}', $this->transport->lastRequest()->body);
        self::assertSame('whsec_abc', $created->secret);
        self::assertSame(['document.rendered'], $created->events);

        $list = $client->webhookEndpoints->list();
        self::assertCount(1, $list);
        foreach ($list as $endpoint) {
            self::assertSame('whe_4Fq9LmZ2xR8tKpWc', $endpoint->id);
        }

        $endpoint = $client->webhookEndpoints->get('whe_4Fq9LmZ2xR8tKpWc');
        self::assertTrue($endpoint->enabled);
        self::assertTrue($endpoint->testMode);
        self::assertSame('https://api.example.test/v1/webhook_endpoints/whe_4Fq9LmZ2xR8tKpWc', $this->transport->lastRequest()->url);
    }
}
