<?php

declare(strict_types=1);

namespace Druckling\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Druckling\Exception\WebhookVerificationException;
use Druckling\Model\WebhookEvent;
use Druckling\Webhook;

final class WebhookTest extends TestCase
{
    private const VECTOR_SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    private const VECTOR_ID = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
    private const VECTOR_TIMESTAMP = 1614265330;
    private const VECTOR_PAYLOAD = '{"test": 2432232314}';
    private const VECTOR_SIGNATURE = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';

    /**
     * @return array<string, string>
     */
    private static function vectorHeaders(string $signature = self::VECTOR_SIGNATURE): array
    {
        return [
            'webhook-id' => self::VECTOR_ID,
            'webhook-timestamp' => (string) self::VECTOR_TIMESTAMP,
            'webhook-signature' => $signature,
        ];
    }

    public function testSignMatchesTheStandardWebhooksTestVector(): void
    {
        self::assertSame(self::VECTOR_SIGNATURE, Webhook::sign(self::VECTOR_SECRET, self::VECTOR_ID, self::VECTOR_TIMESTAMP, self::VECTOR_PAYLOAD));
        self::assertSame(self::VECTOR_SIGNATURE, Webhook::sign('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', self::VECTOR_ID, self::VECTOR_TIMESTAMP, self::VECTOR_PAYLOAD));
    }

    public function testVerifiesTheStandardWebhooksTestVector(): void
    {
        Webhook::verifySignature(self::VECTOR_PAYLOAD, self::vectorHeaders(), self::VECTOR_SECRET, now: self::VECTOR_TIMESTAMP);
        Webhook::verifySignature(self::VECTOR_PAYLOAD, self::vectorHeaders(), 'MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', now: self::VECTOR_TIMESTAMP);
        $this->addToAssertionCount(2);
    }

    public function testRejectsATamperedStandardWebhooksSignature(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('No matching webhook signature found');
        Webhook::verifySignature(self::VECTOR_PAYLOAD, self::vectorHeaders('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OA='), self::VECTOR_SECRET, now: self::VECTOR_TIMESTAMP);
    }

    public function testAcceptsAMultiSignatureHeaderWithOtherVersions(): void
    {
        $header = implode(' ', [
            'v1,Ceo5qEr07ixe2NLpvHk3FH9bwy/WavXrAFQ/9tdO6mc=',
            'v2,Ceo5qEr07ixe2NLpvHk3FH9bwy/WavXrAFQ/9tdO6mc=',
            self::VECTOR_SIGNATURE,
            'v1a,hnO3f9T8Ytu9HwrXslvumlUpqtNVqkhqw/enGzPCXe5BdqzCInXqYXFymVJaA7AZdpXwVLPo3mNl8EM+m7TBAg==',
        ]);
        Webhook::verifySignature(self::VECTOR_PAYLOAD, self::vectorHeaders($header), self::VECTOR_SECRET, now: self::VECTOR_TIMESTAMP);
        $this->addToAssertionCount(1);
    }

    public function testSignatureOfAnotherVersionAloneIsNotEnough(): void
    {
        $this->expectException(WebhookVerificationException::class);
        Webhook::verifySignature(self::VECTOR_PAYLOAD, self::vectorHeaders('v2,' . substr(self::VECTOR_SIGNATURE, 3)), self::VECTOR_SECRET, now: self::VECTOR_TIMESTAMP);
    }

    public function testVectorPayloadIsNotADrucklingEvent(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('not a Druckling event');
        Webhook::verify(self::VECTOR_PAYLOAD, self::vectorHeaders(), self::VECTOR_SECRET, now: self::VECTOR_TIMESTAMP);
    }

    public function testAcceptsSecretsWithoutBase64Padding(): void
    {
        foreach (['MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaS', 'MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSwBr'] as $unpadded) {
            $padded = $unpadded . str_repeat('=', (4 - \strlen($unpadded) % 4) % 4);
            $signature = Webhook::sign($padded, self::VECTOR_ID, self::VECTOR_TIMESTAMP, self::VECTOR_PAYLOAD);
            Webhook::verifySignature(self::VECTOR_PAYLOAD, self::vectorHeaders($signature), $unpadded, now: self::VECTOR_TIMESTAMP);
        }
        $this->addToAssertionCount(2);
    }

    public function testVerifiesADocumentEventSignedByDruckling(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $event = Webhook::verify($fixture['document_event']['body'], $fixture['document_event']['headers'], $fixture['secret'], now: $fixture['timestamp']);

        self::assertSame('evt_Q2m8XkL0pVa7RtYz', $event->id);
        self::assertSame('event', $event->object);
        self::assertSame(WebhookEvent::DOCUMENT_RENDERED, $event->type);
        self::assertTrue($event->testMode);
        self::assertSame('2026-10-25T23:16:40+00:00', $event->createdAt->format(DATE_ATOM));
        self::assertNotNull($event->document);
        self::assertSame('pdf_7no82AG9cHZYjpRJ', $event->document->id);
        self::assertTrue($event->document->isRendered());
        self::assertSame(36033, $event->document->sizeBytes);
        self::assertSame('pdf_7no82AG9cHZYjpRJ', $event->data['id']);
    }

    public function testVerifiesARotationDeliveryWithEitherSecret(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $delivery = $fixture['rotation_event'];
        self::assertCount(2, explode(' ', $delivery['headers']['webhook-signature']));

        foreach ([$fixture['secret'], $fixture['previous_secret']] as $secret) {
            $event = Webhook::verify($delivery['body'], $delivery['headers'], $secret, now: $fixture['timestamp']);
            self::assertSame(WebhookEvent::DOCUMENT_RENDERED, $event->type);
        }
    }

    public function testVerifiesAPingEvent(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $event = Webhook::verify($fixture['ping_event']['body'], $fixture['ping_event']['headers'], $fixture['secret'], now: $fixture['timestamp']);

        self::assertSame(WebhookEvent::WEBHOOK_PING, $event->type);
        self::assertFalse($event->testMode);
        self::assertNull($event->document);
        self::assertFalse($event->isDocumentEvent());
        self::assertSame('ping', $event->data['object']);
        self::assertSame('whe_4Fq9LmZ2xR8tKpWc', $event->data['endpoint_id']);
    }

    public function testAcceptsMixedCaseAndListHeaderValues(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $headers = [];
        foreach ($fixture['document_event']['headers'] as $name => $value) {
            $headers[ucwords($name, '-')] = [$value];
        }

        $event = Webhook::verify($fixture['document_event']['body'], $headers, $fixture['secret'], now: $fixture['timestamp']);
        self::assertSame('evt_Q2m8XkL0pVa7RtYz', $event->id);
    }

    public function testAcceptsServerStyleHeaders(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $server = ['REQUEST_METHOD' => 'POST', 'REQUEST_TIME' => 1792969000, 'argv' => []];
        foreach ($fixture['document_event']['headers'] as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $event = Webhook::verify($fixture['document_event']['body'], $server, $fixture['secret'], now: $fixture['timestamp']);
        self::assertSame('evt_Q2m8XkL0pVa7RtYz', $event->id);
    }

    public function testAcceptsTimestampsWithinTheTolerance(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $delivery = $fixture['document_event'];
        Webhook::verify($delivery['body'], $delivery['headers'], $fixture['secret'], now: $fixture['timestamp'] + 300);
        Webhook::verify($delivery['body'], $delivery['headers'], $fixture['secret'], now: $fixture['timestamp'] - 300);
        $this->addToAssertionCount(2);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejectedDeliveries(): iterable
    {
        yield 'tampered body' => ['tampered body', 'No matching webhook signature found'];
        yield 'wrong secret' => ['wrong secret', 'No matching webhook signature found'];
        yield 'timestamp too old' => ['timestamp too old', 'Webhook timestamp is too old'];
        yield 'timestamp too new' => ['timestamp too new', 'Webhook timestamp is too new'];
        yield 'missing signature header' => ['missing signature header', 'Missing webhook-id, webhook-timestamp or webhook-signature header'];
        yield 'missing id header' => ['missing id header', 'Missing webhook-id, webhook-timestamp or webhook-signature header'];
        yield 'non-numeric timestamp' => ['non-numeric timestamp', 'Invalid webhook-timestamp header'];
        yield 'id swapped' => ['id swapped', 'No matching webhook signature found'];
        yield 'empty secret' => ['empty secret', 'Invalid webhook secret'];
        yield 'secret that is not base64' => ['secret that is not base64', 'Invalid webhook secret'];
    }

    #[DataProvider('rejectedDeliveries')]
    public function testRejects(string $scenario, string $message): void
    {
        $fixture = Fixtures::signedWebhooks();
        $body = $fixture['document_event']['body'];
        $headers = $fixture['document_event']['headers'];
        $secret = $fixture['secret'];
        $now = $fixture['timestamp'];

        match ($scenario) {
            'tampered body' => $body = str_replace('"pages":1', '"pages":2', $body),
            'wrong secret' => $secret = 'whsec_' . base64_encode(str_repeat('x', 32)),
            'timestamp too old' => $now += 301,
            'timestamp too new' => $now -= 301,
            'missing signature header' => $headers = array_diff_key($headers, ['webhook-signature' => true]),
            'missing id header' => $headers = array_diff_key($headers, ['webhook-id' => true]),
            'non-numeric timestamp' => $headers = ['webhook-timestamp' => 'yesterday'] + $headers,
            'id swapped' => $headers = ['webhook-id' => 'evt_other'] + $headers,
            'empty secret' => $secret = '',
            'secret that is not base64' => $secret = 'whsec_not base64!',
            default => throw new \LogicException('Unknown scenario ' . $scenario),
        };

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage($message);
        Webhook::verify($body, $headers, $secret, now: $now);
    }

    public function testDefaultsToTheCurrentTime(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $now = time();
        $body = $fixture['document_event']['body'];
        $headers = [
            'webhook-id' => 'evt_Q2m8XkL0pVa7RtYz',
            'webhook-timestamp' => (string) $now,
            'webhook-signature' => Webhook::sign($fixture['secret'], 'evt_Q2m8XkL0pVa7RtYz', $now, $body),
        ];

        self::assertSame('evt_Q2m8XkL0pVa7RtYz', Webhook::verify($body, $headers, $fixture['secret'])->id);
        $this->expectException(WebhookVerificationException::class);
        Webhook::verify($fixture['document_event']['body'], $fixture['document_event']['headers'], $fixture['secret']);
    }

    public function testRejectsBodiesThatAreNotJson(): void
    {
        $fixture = Fixtures::signedWebhooks();
        $headers = [
            'webhook-id' => 'msg_1',
            'webhook-timestamp' => (string) $fixture['timestamp'],
            'webhook-signature' => Webhook::sign($fixture['secret'], 'msg_1', $fixture['timestamp'], 'not json'),
        ];

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('not valid JSON');
        Webhook::verify('not json', $headers, $fixture['secret'], now: $fixture['timestamp']);
    }
}
