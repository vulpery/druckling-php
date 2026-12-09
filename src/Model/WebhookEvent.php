<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * A verified webhook delivery: `{ id, object: "event", type, created_at, test_mode, data }`.
 */
final class WebhookEvent
{
    public const DOCUMENT_RENDERED = 'document.rendered';
    public const DOCUMENT_FAILED = 'document.failed';
    public const DOCUMENT_EXPIRED = 'document.expired';
    /** The document's copy reached your own bucket; `data.storage` has the object key. */
    public const DOCUMENT_DELIVERED = 'document.delivered';
    /** Copying the document to your bucket failed after every retry; `data.storage.error` says why. */
    public const DOCUMENT_DELIVERY_FAILED = 'document.delivery_failed';
    /** A workflow run finished every step; `data` is the run (`object: "workflow_run"`) with each step's outcome. */
    public const WORKFLOW_RUN_SUCCEEDED = 'workflow.run_succeeded';
    /** A workflow run stopped at a failed step; `data.error` says why. */
    public const WORKFLOW_RUN_FAILED = 'workflow.run_failed';
    /** Sent by "Send test event" in the dashboard; `data` is `{ object: "ping", endpoint_id, message }`. */
    public const WEBHOOK_PING = 'webhook.ping';

    /**
     * @param string $id Same as the `webhook-id` header; use it to drop duplicate deliveries.
     * @param array<mixed> $data The event's payload as sent.
     * @param Document|null $document `$data` as a Document for `document.*` events, otherwise null.
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $object,
        public readonly string $type,
        public readonly \DateTimeImmutable $createdAt,
        public readonly bool $testMode,
        public readonly array $data,
        public readonly ?Document $document,
        public readonly array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'event');
        $type = $f->string('type');
        $payload = $f->nullableArray('data') ?? [];

        return new self(
            id: $f->string('id'),
            object: $f->nullableString('object') ?? 'event',
            type: $type,
            createdAt: $f->dateTime('created_at'),
            testMode: $f->bool('test_mode'),
            data: $payload,
            document: str_starts_with($type, 'document.') && ($payload['object'] ?? null) === 'document' ? Document::fromArray($payload) : null,
            raw: $data,
        );
    }

    public function isDocumentEvent(): bool
    {
        return $this->document !== null;
    }
}
