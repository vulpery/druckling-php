<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

final class EmbedSessionTheme
{
    public const MODE_LIGHT = 'light';
    public const MODE_DARK = 'dark';
    public const MODE_SYSTEM = 'system';

    /**
     * @param string $mode `light`, `dark` or `system` (the MODE_* constants).
     * @param string|null $accent Brand color, e.g. `#0f766e`.
     */
    public function __construct(
        public readonly string $mode,
        public readonly ?string $accent,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'embed_session.theme');

        return new self($f->string('mode'), $f->nullableString('accent'));
    }
}
