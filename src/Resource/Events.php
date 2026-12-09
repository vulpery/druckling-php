<?php

declare(strict_types=1);

namespace Druckling\Resource;

use Druckling\Internal\Requester;
use Druckling\Model\Event;

/**
 * Events start workflows (Workflows page). Needs an API key with `documents:create`.
 */
final class Events
{
    public function __construct(private readonly Requester $requester)
    {
    }

    /**
     * Starts every enabled workflow listening to `$type` in the key's mode; the runs happen in the
     * background. Sending again with the same `$idempotencyKey` within 30 days is safe: it returns
     * the original event with `duplicate` true and starts nothing. Without one the SDK sends a random
     * key, so its own retries after a 5xx or a lost connection never start the workflows twice.
     *
     * @param string $type Event name, e.g. `order.paid`: letters, digits and `. _ : -`.
     * @param array<string, mixed> $data The payload workflows render from (up to 256 KB).
     * @param string|null $idempotencyKey e.g. your order id.
     */
    public function send(string $type, array $data = [], ?string $idempotencyKey = null): Event
    {
        $body = ['type' => $type, 'data' => (object) $data, 'idempotency_key' => $idempotencyKey ?? Requester::newIdempotencyKey()];

        return Event::fromArray($this->requester->request('POST', '/events', body: $body, retrySafe: true));
    }
}
