<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * An event sent with `events->send()`, with the workflow runs it started.
 */
final class Event
{
    /**
     * @param bool $duplicate True when the idempotency key was already used: this is the original event and nothing new ran.
     * @param list<array{id: string, workflow: array{id: string, name: string}, status: string}> $runs One per enabled workflow
     *        listening to the event in the key's mode; `status` is `queued`, `running`, `waiting`, `succeeded` or `failed`.
     * @param array<mixed> $raw The event exactly as the API returned it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $object,
        public readonly string $type,
        public readonly ?string $idempotencyKey,
        public readonly bool $duplicate,
        public readonly array $runs,
        public readonly bool $testMode,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'event');
        /** @var list<array{id: string, workflow: array{id: string, name: string}, status: string}> $runs */
        $runs = array_values($f->array('runs'));

        return new self(
            id: $f->string('id'),
            object: $f->string('object'),
            type: $f->string('type'),
            idempotencyKey: $f->nullableString('idempotency_key'),
            duplicate: $f->bool('duplicate'),
            runs: $runs,
            testMode: $f->bool('test_mode'),
            createdAt: $f->dateTime('created_at'),
            raw: $data,
        );
    }
}
