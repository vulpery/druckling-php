<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * A trial started with Druckling::startTrial(). `key` (`dr_test_…`, full access) is shown only once. It works
 * until `expiresAt` for at most `documentLimit` documents, and every page carries `watermark`, until the
 * person claims the workspace from the email sent to `claimEmail`.
 */
final class TrialKey
{
    public function __construct(
        #[\SensitiveParameter] public readonly string $key,
        public readonly string $workspace,
        public readonly \DateTimeImmutable $expiresAt,
        public readonly int $documentLimit,
        public readonly string $watermark,
        public readonly string $claimEmail,
        public readonly bool $claimEmailSent,
        public readonly int $claimExpiresInDays,
        public readonly string $mcpUrl,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'trial_key');
        $claim = new Fields($f->array('claim'), 'trial_key.claim');

        return new self(
            $f->string('key'),
            $f->string('workspace'),
            $f->dateTime('expires_at'),
            $f->nullableInt('document_limit') ?? 0,
            $f->string('watermark'),
            $claim->string('email'),
            $claim->bool('email_sent'),
            $claim->nullableInt('expires_in_days') ?? 0,
            $f->string('mcp_url'),
        );
    }
}
