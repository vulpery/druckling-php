<?php

declare(strict_types=1);

namespace Druckling\Tests;

use PHPUnit\Framework\TestCase;
use Druckling\Exception\ConflictException;
use Druckling\Exception\PermissionDeniedException;
use Druckling\Model\EmbedSession;
use Druckling\Model\EmbedSessionTheme;
use Druckling\Druckling;

final class EmbedSessionsTest extends TestCase
{
    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    private function client(): Druckling
    {
        return new Druckling(
            apiKey: 'dr_test_123',
            baseUrl: 'https://api.example.test',
            transport: $this->transport,
            sleeper: static function (float $seconds): void {
            },
        );
    }

    public function testCreatesASessionWithOnlyTheTemplate(): void
    {
        $this->transport->push(201, Fixtures::embedSession());

        $session = $this->client()->embedSessions->create('invoice-standard');

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.example.test/v1/embed_sessions', $request->url);
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame('{"template":"invoice-standard"}', $request->body);
        self::assertSame('emb_8Qw2kLm3nP0aB1cD', $session->id);
    }

    public function testMapsEveryOptionToTheWireNames(): void
    {
        $this->transport->push(201, Fixtures::embedSession());

        $this->client()->embedSessions->create(
            template: 'invoice-standard',
            permissions: ['publish' => true, 'assistant' => false],
            expiresIn: 900,
            user: ['id' => 'user_42', 'name' => 'Jane Doe'],
            theme: ['mode' => EmbedSessionTheme::MODE_DARK, 'accent' => '#0f766e'],
        );

        self::assertSame(
            '{"template":"invoice-standard","permissions":{"publish":true,"assistant":false},"expires_in":900,"user":{"id":"user_42","name":"Jane Doe"},"theme":{"mode":"dark","accent":"#0f766e"}}',
            $this->transport->lastRequest()->body,
        );
    }

    public function testDropsUnsetNestedFieldsAndKeepsEmptyOnesObjects(): void
    {
        $this->transport->push(201, Fixtures::embedSession());

        $this->client()->embedSessions->create('t', permissions: [], user: ['id' => 'u', 'name' => null], theme: ['accent' => '#fff']);

        self::assertSame('{"template":"t","permissions":{},"user":{"id":"u"},"theme":{"accent":"#fff"}}', $this->transport->lastRequest()->body);
    }

    public function testParsesTheSession(): void
    {
        $this->transport->push(201, Fixtures::embedSession([
            'user' => ['id' => 'user_42', 'name' => null],
            'theme' => ['mode' => 'system', 'accent' => null],
            'plan' => 'pro',
        ]));

        $session = $this->client()->embedSessions->create('invoice-standard');

        self::assertSame('embed_session', $session->object);
        self::assertSame('https://druckling.app/embed/editor?session=emb_8Qw2kLm3nP0aB1cD#token=dr_embed_secret', $session->url);
        self::assertSame('invoice-standard', $session->template);
        self::assertTrue($session->permissions->publish);
        self::assertFalse($session->permissions->assistant);
        self::assertNotNull($session->user);
        self::assertSame('user_42', $session->user->id);
        self::assertNull($session->user->name);
        self::assertSame(EmbedSessionTheme::MODE_SYSTEM, $session->theme->mode);
        self::assertNull($session->theme->accent);
        self::assertSame(EmbedSession::STATUS_ACTIVE, $session->status);
        self::assertSame('2026-10-26T10:30:00.000+00:00', $session->expiresAt->format('Y-m-d\TH:i:s.vP'));
        self::assertNull($session->revokedAt);
        self::assertTrue($session->testMode);
        self::assertSame('pro', $session->raw['plan']);
    }

    public function testRevokesBySessionIdAndEncodesIt(): void
    {
        $this->transport->push(200, Fixtures::embedSession([
            'url' => null,
            'status' => 'revoked',
            'revoked_at' => '2026-10-26T10:05:00.000Z',
            'user' => null,
        ]));

        $session = $this->client()->embedSessions->revoke('emb/1 x');

        $request = $this->transport->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.example.test/v1/embed_sessions/emb%2F1%20x', $request->url);
        self::assertNull($request->body);
        self::assertSame(EmbedSession::STATUS_REVOKED, $session->status);
        self::assertNull($session->url);
        self::assertNull($session->user);
        self::assertNotNull($session->revokedAt);
        self::assertSame('2026-10-26T10:05:00+00:00', $session->revokedAt->format(\DATE_ATOM));
    }

    public function testThrowsAConflictUntilAnEmbedOriginIsAllowed(): void
    {
        $this->transport->push(409, [
            'defined' => false,
            'code' => 'CONFLICT',
            'status' => 409,
            'message' => 'Add the origin of your app in Settings › Embed',
            'data' => ['code' => 'invalid_state', 'field' => null],
        ]);

        try {
            $this->client()->embedSessions->create('invoice-standard');
            self::fail('Expected a ConflictException');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status);
            self::assertSame('invalid_state', $e->errorCode);
            self::assertSame('Add the origin of your app in Settings › Embed', $e->getMessage());
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testDeniesARenderOnlyKey(): void
    {
        $this->transport->push(403, ['code' => 'FORBIDDEN', 'message' => 'This API key does not have the templates:write permission', 'data' => ['code' => 'forbidden', 'field' => null]]);

        $this->expectException(PermissionDeniedException::class);
        $this->client()->embedSessions->create('invoice-standard');
    }
}
