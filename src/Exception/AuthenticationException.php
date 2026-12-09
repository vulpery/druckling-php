<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * HTTP 401: the API key is missing, invalid or revoked.
 */
class AuthenticationException extends ApiException
{
}
