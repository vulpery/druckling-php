<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

final class DeletedObject
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $object,
        public readonly bool $deleted,
        public readonly array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'deleted_object');

        return new self($f->string('id'), $f->string('object'), $f->bool('deleted'), $data);
    }
}
