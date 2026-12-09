<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * Returned once, by `webhookEndpoints->create()`: store `$secret` now, it can't be read again.
 */
final class WebhookEndpointWithSecret extends WebhookEndpoint
{
    /**
     * @param list<string> $events
     * @param string $secret `whsec_…` signing secret for Webhook::verify().
     * @param array<mixed> $raw
     */
    public function __construct(
        string $id,
        string $object,
        string $url,
        string $description,
        array $events,
        bool $enabled,
        bool $testMode,
        \DateTimeImmutable $createdAt,
        public readonly string $secret,
        array $raw = [],
    ) {
        parent::__construct($id, $object, $url, $description, $events, $enabled, $testMode, $createdAt, $raw);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $endpoint = WebhookEndpoint::fromArray($data);

        return new self(
            $endpoint->id,
            $endpoint->object,
            $endpoint->url,
            $endpoint->description,
            $endpoint->events,
            $endpoint->enabled,
            $endpoint->testMode,
            $endpoint->createdAt,
            secret: (new Fields($data, 'webhook_endpoint'))->string('secret'),
            raw: $data,
        );
    }
}
