<?php

declare(strict_types=1);

namespace Druckling\Tests;

use Druckling\Exception\ConnectionException;
use Druckling\Http\Request;
use Druckling\Http\Response;
use Druckling\Http\Transport;

final class FakeTransport implements Transport
{
    /** @var list<Request> */
    public array $requests = [];

    /** @var list<Response|ConnectionException|\Closure(Request): Response> */
    private array $queue = [];

    /**
     * @param array<mixed>|string $body
     * @param array<string, string> $headers
     */
    public function push(int $status, array|string $body = [], array $headers = []): self
    {
        $encoded = \is_string($body) ? $body : json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR);
        $this->queue[] = new Response($status, $headers + ['content-type' => 'application/json'], $encoded);

        return $this;
    }

    public function pushException(ConnectionException $exception): self
    {
        $this->queue[] = $exception;

        return $this;
    }

    /**
     * @param \Closure(Request): Response $handler
     */
    public function pushHandler(\Closure $handler): self
    {
        $this->queue[] = $handler;

        return $this;
    }

    public function send(Request $request): Response
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException(sprintf('Unexpected request %s %s', $request->method, $request->url));
        }
        if ($next instanceof ConnectionException) {
            throw $next;
        }
        if ($next instanceof \Closure) {
            return $next($request);
        }

        return $next;
    }

    public function lastRequest(): Request
    {
        return $this->requests[\count($this->requests) - 1] ?? throw new \LogicException('No request was sent');
    }

    public function pending(): int
    {
        return \count($this->queue);
    }
}
