<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

class WebhookEndpoint
{
    /**
     * @param list<string> $events e.g. `document.rendered`, `document.failed`, `document.expired`.
     * @param bool $testMode Endpoints belong to the mode of the key that created them.
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $object,
        public readonly string $url,
        public readonly string $description,
        public readonly array $events,
        public readonly bool $enabled,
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
        $f = new Fields($data, 'webhook_endpoint');

        return new self(
            id: $f->string('id'),
            object: $f->string('object'),
            url: $f->string('url'),
            description: $f->string('description'),
            events: $f->stringList('events'),
            enabled: $f->bool('enabled'),
            testMode: $f->bool('test_mode'),
            createdAt: $f->dateTime('created_at'),
            raw: $data,
        );
    }
}
