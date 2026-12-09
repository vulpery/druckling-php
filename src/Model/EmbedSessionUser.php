<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

final class EmbedSessionUser
{
    /**
     * @param string $id Your id for the user.
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $name,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'embed_session.user');

        return new self($f->string('id'), $f->nullableString('name'));
    }
}
