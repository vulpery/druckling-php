<?php

declare(strict_types=1);

namespace Druckling\Http;

use Druckling\Exception\ConnectionException;

/**
 * Sends one HTTP request. Implementations return every response, including 4xx/5xx,
 * and throw ConnectionException (or TimeoutException) only when no response arrived.
 */
interface Transport
{
    /**
     * @throws ConnectionException
     */
    public function send(Request $request): Response;
}
