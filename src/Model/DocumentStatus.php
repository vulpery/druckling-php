<?php

declare(strict_types=1);

namespace Druckling\Model;

/**
 * Values of `Document::$status`. Kept as strings so statuses added later don't break older clients.
 */
final class DocumentStatus
{
    public const QUEUED = 'queued';
    public const RENDERING = 'rendering';
    public const RENDERED = 'rendered';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';

    private function __construct()
    {
    }
}
