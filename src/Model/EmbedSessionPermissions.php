<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

final class EmbedSessionPermissions
{
    /**
     * @param bool $publish The user can publish new versions.
     * @param bool $assistant The AI assistant is offered; false when the plan doesn't include it, even if you asked for it.
     */
    public function __construct(
        public readonly bool $publish,
        public readonly bool $assistant,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'embed_session.permissions');

        return new self($f->bool('publish'), $f->bool('assistant'));
    }
}
