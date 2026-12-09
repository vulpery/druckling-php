<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * HTTP 403: the API key lacks the permission, e.g. a render-only key managing webhooks.
 */
class PermissionDeniedException extends ApiException
{
}
