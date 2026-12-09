<?php

declare(strict_types=1);

namespace Druckling\Exception;

use Druckling\Model\Document;

/**
 * `documents->wait()` gave up before the document finished; `$document` is the last state seen.
 */
class WaitTimeoutException extends DrucklingException
{
    public function __construct(public readonly Document $document, float $timeout)
    {
        parent::__construct(sprintf('Document %s is still %s after %s s', $document->id, $document->status, rtrim(rtrim(number_format($timeout, 1, '.', ''), '0'), '.')));
    }
}
