<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

final class DocumentError
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly ?string $field,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'document.error');

        return new self($f->string('code'), $f->string('message'), $f->nullableString('field'));
    }
}
