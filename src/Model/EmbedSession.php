<?php

declare(strict_types=1);

namespace Druckling\Model;

use Druckling\Internal\Fields;

/**
 * A session of the embedded template editor for one of your users.
 */
final class EmbedSession
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_REVOKED = 'revoked';

    /**
     * @param string|null $url The editor page for the iframe (or `mountEditor` from `@druckling/embed`). Only
     *                         returned by `embedSessions->create()`, null afterwards. It carries the session
     *                         token in its fragment: hand it to the signed-in user's browser only, never log or cache it.
     * @param string $template Slug of the template the session edits.
     * @param EmbedSessionUser|null $user Your user, as you described them.
     * @param string $status `active`, `expired` or `revoked` (the STATUS_* constants).
     * @param array<mixed> $raw The session exactly as the API returned it.
     * @param string $locale Language of the editor: `en`, `de`, `fr`, `es` or `pt`.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $object,
        public readonly ?string $url,
        public readonly string $template,
        public readonly EmbedSessionPermissions $permissions,
        public readonly ?EmbedSessionUser $user,
        public readonly EmbedSessionTheme $theme,
        public readonly string $status,
        public readonly \DateTimeImmutable $expiresAt,
        public readonly ?\DateTimeImmutable $revokedAt,
        public readonly bool $testMode,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array $raw = [],
        public readonly string $locale = 'en',
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = new Fields($data, 'embed_session');
        $user = $f->nullableArray('user');

        return new self(
            id: $f->string('id'),
            object: $f->string('object'),
            url: $f->nullableString('url'),
            template: $f->string('template'),
            permissions: EmbedSessionPermissions::fromArray($f->array('permissions')),
            user: $user === null ? null : EmbedSessionUser::fromArray($user),
            theme: EmbedSessionTheme::fromArray($f->array('theme')),
            status: $f->string('status'),
            expiresAt: $f->dateTime('expires_at'),
            revokedAt: $f->nullableDateTime('revoked_at'),
            testMode: $f->bool('test_mode'),
            createdAt: $f->dateTime('created_at'),
            raw: $data,
            locale: $f->nullableString('locale') ?? 'en',
        );
    }
}
