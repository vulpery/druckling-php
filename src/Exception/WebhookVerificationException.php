<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * A webhook request is not authentic: bad or missing signature, stale timestamp or malformed payload.
 */
class WebhookVerificationException extends DrucklingException
{
}
