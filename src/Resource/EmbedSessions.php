<?php

declare(strict_types=1);

namespace Druckling\Resource;

use Druckling\Internal\Requester;
use Druckling\Model\EmbedSession;

/**
 * Sessions of the embedded template editor. Needs a full-access API key (`templates:write`).
 * Create them on your server and give the `url` to the signed-in user's browser, which mounts it
 * with `mountEditor` from `@druckling/embed` (or in an iframe).
 */
final class EmbedSessions
{
    public function __construct(private readonly Requester $requester)
    {
    }

    /**
     * Lets one of your users edit one template. The returned `url` carries the session token in its
     * fragment: hand it to that user's browser only, never log or cache it. Sessions last 30 minutes
     * by default; when one expires the editor sends a `session_expired` error event to your page, and
     * you create a new session. Throws a ConflictException (`invalid_state`) until an origin is allowed
     * in Settings › Embed.
     *
     * @param string $template Slug of the template to edit, e.g. `invoice-standard`.
     * @param array{publish?: bool, assistant?: bool}|null $permissions Both default to false: the user edits the draft, you publish.
     * @param int|null $expiresIn Seconds until the session ends, 60–3600 (default 1800).
     * @param array{id: string, name?: string|null}|null $user Who is editing; shown in request logs and on the versions they publish.
     * @param array{mode?: string, accent?: string}|null $theme `mode` is `light` (default), `dark` or `system`; `accent` is `#rgb` or `#rrggbb`.
     * @param string|null $locale The editor's language: `en` (default), `de`, `fr`, `es` or `pt`.
     */
    public function create(
        string $template,
        ?array $permissions = null,
        ?int $expiresIn = null,
        ?array $user = null,
        ?array $theme = null,
        ?string $locale = null,
    ): EmbedSession {
        $body = ['template' => $template];
        if ($permissions !== null) {
            $body['permissions'] = self::object($permissions);
        }
        if ($expiresIn !== null) {
            $body['expires_in'] = $expiresIn;
        }
        if ($user !== null) {
            $body['user'] = self::object($user);
        }
        if ($theme !== null) {
            $body['theme'] = self::object($theme);
        }
        if ($locale !== null) {
            $body['locale'] = $locale;
        }

        return EmbedSession::fromArray($this->requester->request('POST', '/embed_sessions', body: $body));
    }

    /**
     * Ends a session right away, e.g. when the user signs out of your product. Revoking twice is fine.
     */
    public function revoke(string $id): EmbedSession
    {
        return EmbedSession::fromArray($this->requester->request('DELETE', '/embed_sessions/' . rawurlencode($id)));
    }

    /**
     * Drops unset fields; an empty array must still encode as a JSON object.
     *
     * @param array<string, mixed> $fields
     */
    private static function object(array $fields): object
    {
        return (object) array_filter($fields, static fn (mixed $value): bool => $value !== null);
    }
}
