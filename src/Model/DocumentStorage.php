<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * The document's copy in your own S3-compatible bucket: `pending` until uploaded (retried with backoff
 * for about 2.5 hours), then `delivered` (with its object `key`) or `failed` (with the bucket's `error`).
 */
final class DocumentStorage
{
    public const PENDING = 'pending';
    public const DELIVERED = 'delivered';
    public const FAILED = 'failed';

    /**
     * @param string $bucket Bucket connection id, e.g. `stb_5Tq2NcX8vLw3ZpRa`.
     * @param string $status `pending`, `delivered` or `failed`.
     * @param string|null $key Object key in your bucket.
     * @param string|null $error What the bucket answered on the last failed attempt.
     */
    public function __construct(
        public readonly string $bucket,
        public readonly string $status,
        public readonly ?string $key,
        public readonly ?string $error,
        public readonly int $attempts,
        public readonly ?\DateTimeImmutable $deliveredAt,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'document.storage');

        return new self(
            $f->string('bucket'),
            $f->string('status'),
            $f->nullableString('key'),
            $f->nullableString('error'),
            $f->nullableInt('attempts') ?? 0,
            $f->nullableDateTime('delivered_at'),
        );
    }
}
