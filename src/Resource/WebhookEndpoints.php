<?php

declare(strict_types=1);

namespace Druckling\Resource;

use Druckling\Internal\Requester;
use Druckling\Model\DeletedObject;
use Druckling\Model\ListResponse;
use Druckling\Model\WebhookEndpoint;
use Druckling\Model\WebhookEndpointWithSecret;

/**
 * Needs a full-access API key. Endpoints belong to the key's mode (test or live).
 */
final class WebhookEndpoints
{
    public function __construct(private readonly Requester $requester)
    {
    }

    /**
     * @param string $url Public https:// URL that answers 2xx within 10 seconds.
     * @param array<string> $events e.g. `[WebhookEvent::DOCUMENT_RENDERED, WebhookEvent::DOCUMENT_FAILED]`.
     */
    public function create(string $url, array $events, ?string $description = null): WebhookEndpointWithSecret
    {
        $body = ['url' => $url, 'events' => array_values($events)];
        if ($description !== null) {
            $body['description'] = $description;
        }

        return WebhookEndpointWithSecret::fromArray($this->requester->request('POST', '/webhook_endpoints', body: $body));
    }

    /**
     * @return ListResponse<WebhookEndpoint>
     */
    public function list(): ListResponse
    {
        $response = $this->requester->request('GET', '/webhook_endpoints');
        $endpoints = [];
        foreach (\is_array($response['data'] ?? null) ? $response['data'] : [] as $item) {
            if (\is_array($item)) {
                $endpoints[] = WebhookEndpoint::fromArray($item);
            }
        }

        return new ListResponse($endpoints);
    }

    public function get(string $id): WebhookEndpoint
    {
        return WebhookEndpoint::fromArray($this->requester->request('GET', '/webhook_endpoints/' . rawurlencode($id)));
    }

    public function delete(string $id): DeletedObject
    {
        return DeletedObject::fromArray($this->requester->request('DELETE', '/webhook_endpoints/' . rawurlencode($id)));
    }
}
