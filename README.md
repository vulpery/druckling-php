# Druckling PHP SDK

The official PHP client for **[Druckling](https://druckling.app)**: design PDF templates visually, bind `{{variables}}`, and render invoices, certificates, tickets and reports from your PHP app. It also verifies Druckling's signed webhooks.

- PHP 8.1+, typed models, one exception class per error
- No runtime dependencies beyond `ext-curl` and `ext-json`; any PSR-18 client works too
- Automatic retries with backoff, auto-pagination, polling for async renders

[Install](#install) · [Quickstart](#quickstart) · [Configuration](#configuration) · [Async rendering](#async-rendering) · [Languages](#languages) · [Listing documents](#listing-documents) · [Templates](#templates) · [Errors](#error-handling) · [Webhooks](#webhooks) · [Embedded editor](#embedded-editor) · [Test and live keys](#test-and-live-keys) · [Data location](#data-location) · [Development](#development)

## Install

```bash
composer require druckling/druckling-php
```

## Quickstart

Create an API key in your Druckling workspace under **Developers → API keys** and expose it as `DRUCKLING_API_KEY`. Then render the `invoice-standard` template and save the PDF:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Druckling\Druckling;

$druckling = new Druckling(); // reads DRUCKLING_API_KEY

$document = $druckling->documents->create(
    template: 'invoice-standard',
    data: [
        'invoice' => ['number' => 'INV-2041', 'due_date' => '2026-11-22'],
        'customer' => ['name' => 'Northwind Ltd.', 'address' => '12 Pier St, Leeds'],
        'line_items' => [
            ['description' => 'Brand identity — phase 2', 'qty' => 1, 'rate' => 4800, 'amount' => 4800],
            ['description' => 'Design system audit', 'qty' => 12, 'rate' => 180, 'amount' => 2160],
        ],
        'totals' => ['subtotal' => 6960, 'tax' => 557, 'amount' => 7517],
        'payment' => ['url' => 'https://pay.example.com/INV-2041'],
    ],
    filename: 'INV-2041.pdf',
);

echo $document->status;  // "rendered"
echo $document->url;     // signed download link, valid until $document->expiresAt

$druckling->documents->downloadTo($document, __DIR__ . '/INV-2041.pdf');
```

`create()` renders synchronously and returns a `Druckling\Model\Document` with `id`, `status`, `pages`, `sizeBytes`, `url`, `expiresAt`, `testMode` and more. `download()` returns the PDF bytes as a string if you'd rather stream or attach them; it fetches the file from the signed URL without sending your API key.

Options for `create()`: `version` pins a published template version (`latest` by default), `filename` names the PDF, `async: true` queues the render (see below), `language` picks one of the template's languages (see [Languages](#languages)). Data is sent as JSON; an empty top-level array becomes `{}`. For an empty object deeper in the payload pass `new \stdClass()`.

## Configuration

```php
use Druckling\Druckling;

$druckling = new Druckling(
    apiKey: 'dr_live_…',                       // default: DRUCKLING_API_KEY
    baseUrl: 'https://druckling.app',       // default: DRUCKLING_BASE_URL, then this URL
    timeout: 60.0,                             // seconds per attempt
    maxRetries: 2,
    defaultHeaders: ['X-Correlation-Id' => 'checkout-42'],
);

$patient = $druckling->withOptions(timeout: 120.0, maxRetries: 4); // a copy with other settings
```

| Option | Default | Notes |
|---|---|---|
| `apiKey` | `DRUCKLING_API_KEY` | `dr_test_…` or `dr_live_…`. Sent as `Authorization: Bearer …`. |
| `baseUrl` | `DRUCKLING_BASE_URL`, then `https://druckling.app` | Druckling's hosted API. For a preview deployment, pass its origin, e.g. `https://druckling.example.com`. With or without a trailing `/v1` both work. |
| `timeout` | `60.0` | Seconds per attempt. Synchronous renders happen inside the request, so leave room for large documents. |
| `maxRetries` | `2` | See below. `0` turns retries off. |
| `transport` | `CurlTransport` | Any `Druckling\Http\Transport`, e.g. the PSR-18 adapter. |
| `defaultHeaders` | `[]` | Extra headers on every API request. |

**Retries.** Rate-limited requests (`429`, except `quota_exceeded`) are retried for every method. `5xx` responses, `408`, timeouts and network errors are retried for `GET` and `DELETE`, and for `documents->create()` and `events->send()`: those are sent with an idempotency key, so a retry never renders a document twice or starts a workflow twice (`documents->create()` also retries the `409` answered while the first attempt is still rendering). Each `documents->create()` call gets a new random `Idempotency-Key`, reused by its retries; pass `idempotencyKey: 'invoice-2044'` to also be safe when your own code sends the render again (24 hours). `documents->validate()` changes nothing and is retried too. Other `POST` requests (`webhookEndpoints->create()`, `embedSessions->create()`) aren't retried after a `5xx` or a network error. Waits grow exponentially from 0.5 s to at most 8 s with jitter, or follow the server's `Retry-After` header when it asks for 60 s or less.

### PSR-18 clients

The built-in transport uses ext-curl and reuses connections. To go through Guzzle, Symfony HttpClient or any other PSR-18 client (for proxies, middleware or tracing), wrap it in `Psr18Transport` together with PSR-17 factories:

```bash
composer require guzzlehttp/guzzle
```

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Druckling\Http\Psr18Transport;
use Druckling\Druckling;

$factory = new HttpFactory();
$druckling = new Druckling(transport: new Psr18Transport(new Client(['timeout' => 60]), $factory, $factory));
```

With a PSR-18 client, timeouts are whatever that client is configured with.

## Async rendering

Pass `async: true` to queue the render and get the document back immediately with status `queued`. Then either wait for a webhook (below) or poll:

```php
use Druckling\Exception\DocumentFailedException;
use Druckling\Exception\WaitTimeoutException;

$queued = $druckling->documents->create(template: 'invoice-standard', data: $data, async: true);

try {
    $document = $druckling->documents->wait($queued, timeout: 120.0, interval: 1.0);
    $pdf = $druckling->documents->download($document);
} catch (DocumentFailedException $e) {
    echo $e->document->error?->message;     // the render failed or the document expired
} catch (WaitTimeoutException $e) {
    echo $e->document->status;              // still queued/rendering; try again later
}
```

`wait()` accepts a `Document` or an id, returns as soon as the status is `rendered`, and polls `GET /v1/documents/{id}` every `interval` seconds until `timeout`. Every poll counts toward your key's rate limit, so prefer webhooks for long queues.

## Languages

A template can have several languages: a default one plus translations, e.g. an invoice in English, German and French. Pass `language` to render one of them:

```php
$druckling->templates->get('invoice-standard')->languages; // ['en', 'de', 'fr'], default first

$rechnung = $druckling->documents->create(
    template: 'invoice-standard',
    data: $data,
    filename: 'RE-2041.pdf',
    language: 'de',
);

echo $rechnung->language; // "de"
```

Without `language` the template's default (`$template->language`) is used. Texts without a translation fall back to the default language; numbers, dates, hyphenation and the PDF's language metadata follow the chosen one. A regional tag such as `de-AT` renders `de`. A language the template doesn't have throws a `ValidationException` with `$e->field === 'language'`.

## Listing documents

`documents->list()` returns a `CursorPage`, newest first. `$page->data` holds the current page; iterating the page walks every matching document and fetches further pages as needed:

```php
foreach ($druckling->documents->list(status: 'rendered', template: 'invoice-standard') as $document) {
    echo $document->id, ' ', $document->createdAt->format('c'), PHP_EOL;
}

$page = $druckling->documents->list(limit: 25);
$page->data;           // up to 25 documents
$page->hasNextPage();  // bool
$page->nextPage();     // the next CursorPage, or null
$page->nextCursor;     // pass it as list(cursor: …) to resume later
```

To check a payload without rendering it, `documents->validate('invoice-standard', $data)` returns a `DataValidation` (`valid`, `errorCount`, `errors`), with the same fields and messages a failed render would list. Nothing is rendered or counted.

Filters: `limit` (1–100), `cursor`, `status` (`queued`, `rendering`, `rendered`, `failed`, `expired`; constants in `Druckling\Model\DocumentStatus`), `template` (slug). Fetch one document with `documents->get('pdf_…')`.

## Templates

```php
foreach ($druckling->templates->list() as $template) {
    echo $template->slug, ' ', $template->status, ' v', $template->latestVersion ?? '-', PHP_EOL;
}

$template = $druckling->templates->get('invoice-standard');
$template->requiredFields; // ['invoice.number', 'customer.name', 'line_items[].qty', …]
$template->languages;      // ['en', 'de'], default ($template->language) first
$template->jsonSchema;     // the JSON Schema `data` must match
$template->sampleData;     // data that renders; handy for a first test

$preview = $druckling->documents->create(template: $template->slug, data: $template->sampleData);
```

Only `published` templates render.

## Error handling

Every exception extends `Druckling\Exception\DrucklingException`. When the API answers with an error you get an `ApiException` subclass with `status`, `errorCode` (Druckling's machine-readable code), `getMessage()`, `field`, `errors`, `documentId`, `retryAfter`, `requestId` (quote it to support) and the decoded `body`.

```php
use Druckling\Exception\ApiException;
use Druckling\Exception\AuthenticationException;
use Druckling\Exception\RateLimitException;
use Druckling\Exception\ValidationException;

try {
    $druckling->documents->create(template: 'invoice-standard', data: ['customer' => ['name' => 'Northwind Ltd.']]);
} catch (ValidationException $e) {
    echo $e->getMessage(), PHP_EOL;          // "Required field invoice was missing from the request payload"
    foreach ($e->errors as $error) {
        echo "{$error->field}: {$error->message}", PHP_EOL;   // customer.address: missing required field customer.address
    }
    $e->messagesByField();                    // ['customer.address' => ['missing required field customer.address'], …]
    $e->documentId;                           // the failed document, visible in the dashboard logs
} catch (AuthenticationException $e) {
    // wrong, revoked or missing API key
} catch (RateLimitException $e) {
    // still limited after the automatic retries; $e->retryAfter may say how long to wait
} catch (ApiException $e) {
    error_log("Druckling {$e->status} {$e->errorCode}: {$e->getMessage()} ({$e->requestId})");
}
```

| Exception | When | `errorCode` |
|---|---|---|
| `ValidationException` | `400` invalid request, `422` data doesn't match the template schema or breaks an e-invoice rule. `errors` lists every field. | `schema_validation_failed`, `validation_failed`, `bad_request` |
| `AuthenticationException` | `401` missing, invalid or revoked key | `unauthorized` |
| `PermissionDeniedException` | `403` the key lacks the permission, e.g. a render-only key managing webhooks | `forbidden` |
| `NotFoundException` | `404` unknown document, template or endpoint (or one from the other mode) | `not_found` |
| `ConflictException` | `409` the resource's state doesn't allow it | `conflict`, `invalid_state` |
| `RenderException` | the template failed to render or timed out | `render_failed`, `render_timeout` |
| `RateLimitException` | `429` too many requests (retried first) | `rate_limited` |
| `QuotaExceededException` | `429` plan limit reached; a `RateLimitException` that is never retried | `quota_exceeded` |
| `ServerException` | `5xx` | varies |
| `ApiException` | any other error status; a failed download from a signed URL; a 2xx that isn't JSON (e.g. a proxy page) | varies, `download_failed`, `invalid_response` |
| `ConnectionException` / `TimeoutException` | no response: DNS, TLS, network, timeout | — |
| `DocumentFailedException` | `wait()`/`download()` found the document `failed` or `expired`; `->document` | — |
| `WaitTimeoutException` | `wait()` ran out of time; `->document` is the last state | — |
| `WebhookVerificationException` | a webhook failed verification | — |

`getCode()` returns the HTTP status for `ApiException`s.

## Webhooks

Druckling can call your HTTPS endpoint when a document is `document.rendered`, `document.failed` or `document.expired`. Create an endpoint once (needs a full-access key) and store the secret; it is only returned here:

```php
use Druckling\Model\WebhookEvent;

$endpoint = $druckling->webhookEndpoints->create(
    url: 'https://example.com/webhooks/druckling',
    events: [WebhookEvent::DOCUMENT_RENDERED, WebhookEvent::DOCUMENT_FAILED],
    description: 'Invoice mailer',
);
$endpoint->secret; // "whsec_…" — save it, e.g. as DRUCKLING_WEBHOOK_SECRET

$druckling->webhookEndpoints->list();
$druckling->webhookEndpoints->get($endpoint->id);
$druckling->webhookEndpoints->delete($endpoint->id);
```

Deliveries follow the [Standard Webhooks](https://www.standardwebhooks.com/) spec: an HMAC-SHA256 signature over `{webhook-id}.{webhook-timestamp}.{raw body}`. `Webhook::verify()` checks the signature and that the timestamp is within 5 minutes, then returns a typed `WebhookEvent`. Always pass the **raw** body, before any JSON decoding.

### Plain PHP

```php
use Druckling\Exception\WebhookVerificationException;
use Druckling\Model\WebhookEvent;
use Druckling\Webhook;

try {
    $event = Webhook::verify(file_get_contents('php://input'), getallheaders(), (string) getenv('DRUCKLING_WEBHOOK_SECRET'));
} catch (WebhookVerificationException $e) {
    http_response_code(401);
    exit;
}

if ($event->type === WebhookEvent::DOCUMENT_RENDERED && $event->document !== null) {
    $pdf = $druckling->documents->download($event->document->id); // fetches a fresh signed URL
    // e-mail it, store it, …
}

http_response_code(204);
```

`$_SERVER` works as the headers array too (`HTTP_WEBHOOK_ID` …).

### Laravel

In `routes/api.php` (no CSRF middleware there):

```php
use Illuminate\Http\Request;
use Druckling\Exception\WebhookVerificationException;
use Druckling\Webhook;

Route::post('/webhooks/druckling', function (Request $request) {
    try {
        $event = Webhook::verify($request->getContent(), $request->headers->all(), config('services.druckling.webhook_secret'));
    } catch (WebhookVerificationException) {
        abort(401);
    }

    if ($event->document !== null) {
        ProcessRenderedDocument::dispatch($event->type, $event->document->id);
    }

    return response()->noContent();
});
```

In Symfony use `$request->getContent()` and `$request->headers->all()` the same way; with any PSR-7 request use `(string) $request->getBody()` and `$request->getHeaders()`.

### Event payload

```php
$event->id;         // "evt_…", identical to the webhook-id header; use it to ignore duplicate deliveries
$event->type;       // "document.rendered", "document.failed", "document.expired" or "webhook.ping"
$event->createdAt;  // DateTimeImmutable
$event->testMode;   // true for events from dr_test_ renders
$event->document;   // Druckling\Model\Document for document.* events, otherwise null
$event->data;       // the raw `data` object
```

- **Retries.** Druckling retries deliveries that don't get a `2xx` within 10 seconds, for about 8.6 hours, with the same `webhook-id`. Answer quickly and do the work in a queue.
- **Secret rotation.** While a rotated secret is in its grace period, deliveries carry one signature per active secret (`v1,… v1,…`); verification passes with either secret, so switch your configuration whenever convenient.
- **Test events.** **Send test event** in the dashboard delivers `webhook.ping` with `data` = `{ object: "ping", endpoint_id, message }` and no document.
- **Your own tests.** `Webhook::sign($secret, $id, $timestamp, $body)` produces the `webhook-signature` value Druckling would send.

## Embedded editor

Let your users edit a template inside your own product, in Druckling's white-label editor. First allow the origin of your app in **Settings › Embed**. Then, when a signed-in user opens the editor, your backend creates a short-lived embed session (needs a full-access key) and hands its `url` to that user's browser:

```php
use Druckling\Druckling;

$druckling = new Druckling(); // a full-access key from DRUCKLING_API_KEY

// Your endpoint, e.g. POST /template-editor, after your own login check
$session = $druckling->embedSessions->create(
    template: 'invoice-standard',
    permissions: ['publish' => true], // default false: the user edits the draft, you publish
    user: ['id' => (string) $user->id, 'name' => $user->name], // shown in logs and on published versions
    theme: ['mode' => 'system', 'accent' => '#0f766e'],
    expiresIn: 1800, // seconds, 60–3600 (default 30 minutes)
);

header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['url' => $session->url]);
```

The page loads the `url` in an iframe, or mounts it with `mountEditor({ url, container })` from the dependency-free browser package `@druckling/embed`.

- The `url` carries the session token in its fragment (`#token=…`), which browsers never send to servers. Give it only to the signed-in user's browser; never log, cache or store it. It is returned only by `create()`.
- Sessions last 30 minutes by default, at most an hour. When one expires the editor sends a `session_expired` error event to the page; create a new session to continue. Drafts are saved as the user edits.
- `$druckling->embedSessions->revoke($session->id)` ends a session right away, e.g. when the user signs out; revoking twice is fine. It returns the session with `status` `revoked` (`EmbedSession::STATUS_REVOKED`) and a null `url`.
- `permissions: ['assistant' => true]` offers the AI assistant on plans that include it; the returned `$session->permissions->assistant` says whether it is on.
- Errors: `ConflictException` (`invalid_state`) until an origin is allowed in Settings › Embed, `PermissionDeniedException` for a render-only key, `ValidationException` for bad options, `RateLimitException` beyond 60 sessions a minute per workspace.

## Test and live keys

- `dr_test_…` keys are for development: test renders are free and never count toward your usage, and their documents, logs and webhook endpoints are kept apart from live data. `$document->testMode` and `$event->testMode` tell you which mode you're in.
- `dr_live_…` keys are for production; live renders count toward your plan's quota.
- A webhook endpoint belongs to the mode of the key that created it and only receives that mode's events.
- Keep keys on your server. Never ship them to a browser or mobile app.

## Data location

Druckling runs and stores data in the EU, in Frankfurt, Germany: the API, rendering, file storage and job queues. Rendered PDFs are kept in private storage and handed out through signed links that expire.

## Requirements

- PHP 8.1 or newer with `ext-curl` and `ext-json` (both standard)
- Optional: a PSR-18 client and PSR-17 factories for `Psr18Transport`

## Development

```bash
composer install
composer test          # unit tests, no network
composer analyse       # PHPStan, level max
DRUCKLING_API_KEY=dr_test_… DRUCKLING_BASE_URL=http://localhost:3000 composer test:live
```

The live suite renders `invoice-standard`, downloads the PDF, pages through documents, creates and deletes a webhook endpoint and checks the error mapping against a real deployment. It needs a full-access test key and is skipped without `DRUCKLING_API_KEY`. Against `next dev` the async-render check is skipped, because the local server has no Vercel Queues consumer.

The webhook tests verify the [Standard Webhooks](https://github.com/standard-webhooks/standard-webhooks) published test vector and deliveries signed by Druckling's own signer (`tests/fixtures/druckling-signed-webhooks.json`).

### Publishing

The SDK is developed in Druckling's main repository and mirrored to [github.com/vulpery/druckling-php](https://github.com/vulpery/druckling-php), which Packagist reads. Every change is copied there as a snapshot commit, and a release is a `vX.Y.Z` tag on the mirror. The CI workflow in `.github/workflows/ci.yml` runs in the mirror.

## License

MIT, see [LICENSE](LICENSE).
