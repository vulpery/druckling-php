<?php

declare(strict_types=1);

namespace Druckling\Exception;

use Druckling\Model\Document;

/**
 * The document ended `failed` or `expired`, so there is no PDF to wait for or download.
 */
class DocumentFailedException extends DrucklingException
{
    public function __construct(public readonly Document $document)
    {
        $reason = $document->error !== null ? ': ' . $document->error->message : '';
        parent::__construct(sprintf('Document %s %s%s', $document->id, $document->status, $reason));
    }
}
