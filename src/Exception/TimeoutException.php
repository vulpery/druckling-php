<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * The request did not complete within the configured timeout.
 */
class TimeoutException extends ConnectionException
{
}
