<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * HTTP 429 `quota_exceeded`: the plan's live document limit is reached. Never retried.
 */
class QuotaExceededException extends RateLimitException
{
}
