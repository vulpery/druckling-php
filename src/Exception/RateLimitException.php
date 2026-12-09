<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * HTTP 429: too many requests. Retried automatically; `$retryAfter` holds the server's hint in seconds.
 */
class RateLimitException extends ApiException
{
}
