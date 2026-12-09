<?php

declare(strict_types=1);

namespace Druckling\Exception;

/**
 * HTTP 404: the document, template or webhook endpoint does not exist (in this key's mode).
 */
class NotFoundException extends ApiException
{
}
