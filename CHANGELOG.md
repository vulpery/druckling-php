# Changelog

All notable changes to `druckling/druckling-php` are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses [Semantic Versioning](https://semver.org/).

## 0.1.1 (2026-12-10)

- `embedSessions->create(..., locale: 'es')` also accepts Spanish (`es`) and Portuguese (`pt`).

## 0.1.0 (2026-12-09)

- `embedSessions->create(..., locale: 'de')` opens the editor in English (`en`, default), German (`de`) or French (`fr`); `EmbedSession::$locale`.
- `Druckling::startTrial($email)` starts a trial for someone without an account (`POST /v1/trial_keys`, no API key needed) and returns a `TrialKey`. Not retried.
- `documents->validate(template, data, version, language)` checks a payload exactly as `documents->create()` would (`POST /v1/documents/validate`) without rendering or counting it, and returns a `DataValidation` (`valid`, `errorCount`, `errors` of `DataValidationError` with `field`, `message`, `code`, `rule`). Retried like a `GET`.
- Safe retries for renders: `documents->create()` sends an `Idempotency-Key` (a random UUID per call, or `idempotencyKey: ...`) and is now retried after `5xx`, timeouts, network errors and the `409` of a first attempt still rendering, without rendering or counting the document twice. `events->send()` sends a random `idempotency_key` when you pass none and is retried the same way.
- Workflows: `events->send(type, data, idempotencyKey)` starts the workflows listening to an event (`POST /v1/events`) and returns an `Event` with its `runs`; the `WebhookEvent::WORKFLOW_RUN_SUCCEEDED` / `WORKFLOW_RUN_FAILED` event types.
- Your own buckets: `documents->create(..., storage: ['bucket' => 'default'])` (or a bucket id, or `false` to skip the template's rule) copies the file to an S3-compatible bucket; `Document::$storage` (`DocumentStorage`: `bucket`, `status`, `key`, `error`, `attempts`, `deliveredAt`) and the `WebhookEvent::DOCUMENT_DELIVERED` / `DOCUMENT_DELIVERY_FAILED` event types.
- Embed sessions for the white-label template editor: `embedSessions->create()` (`template`, `permissions`, `expiresIn`, `user`, `theme`; returns an `EmbedSession` whose `url` the browser loads, e.g. with `@druckling/embed`) and `embedSessions->revoke()`, with the `EmbedSession`, `EmbedSessionPermissions`, `EmbedSessionUser` and `EmbedSessionTheme` models.

- `Druckling` client: API key from the constructor or `DRUCKLING_API_KEY`, configurable base URL (`DRUCKLING_BASE_URL`), timeout, retries and default headers; `withOptions()`.
- Documents: `create()` (sync or `async: true`), `get()`, `list()` with auto-paginating `CursorPage`, `wait()`, `download()` and `downloadTo()`.
- E-invoices: `format` on `create()` and `Document` (`pdf`, `png` or `xml`), `Document::$contentType`, and `EInvoice` for Factur-X, XRechnung and Peppol BIS (`format`, `syntax`, `profile`, `customizationId`, `attachment`).
- Templates: `list()` and `get()` with JSON Schema and sample data.
- Webhook endpoints: `create()` (returns the signing secret once), `list()`, `get()`, `delete()`.
- Languages: `documents->create(..., language: 'de')` renders one of a template's translations; `Document::$language`, `Template::$language` (default) and `Template::$languages`.
- `Webhook::verify()`, `Webhook::verifySignature()` and `Webhook::sign()` for Standard Webhooks signatures, with a 5 minute timestamp tolerance and secret rotation support.
- Typed exceptions per error code (`ValidationException` with field errors, `AuthenticationException`, `RateLimitException`, `QuotaExceededException`, …).
- Retries with exponential backoff for rate limits on every request, and for 5xx and network errors on GET/DELETE; honours `Retry-After`.
- Transports: built-in curl transport (no dependencies) and a PSR-18 adapter.
