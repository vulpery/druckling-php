<?php

declare(strict_types=1);

namespace Druckling;

use Druckling\Exception\DrucklingException;
use Druckling\Exception\WebhookVerificationException;
use Druckling\Model\WebhookEvent;

/**
 * Verifies Druckling webhook deliveries (Standard Webhooks: `webhook-id`, `webhook-timestamp`,
 * `webhook-signature: v1,<base64 HMAC-SHA256 of "{id}.{timestamp}.{body}">`).
 */
final class Webhook
{
    public const DEFAULT_TOLERANCE = 300;
    private const SECRET_PREFIX = 'whsec_';

    private function __construct()
    {
    }

    /**
     * Checks signature and timestamp, then returns the event.
     *
     * @param string $rawBody The request body exactly as received, before any JSON decoding.
     * @param array<mixed> $headers e.g. getallheaders(), a PSR-7 `getHeaders()`, or `$_SERVER`.
     * @param string $secret The endpoint's `whsec_…` signing secret.
     * @param int $tolerance Seconds the timestamp may differ from now.
     * @param int|null $now Unix time to check against; defaults to the current time.
     *
     * @throws WebhookVerificationException
     */
    public static function verify(string $rawBody, array $headers, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): WebhookEvent
    {
        self::verifySignature($rawBody, $headers, $secret, $tolerance, $now);

        try {
            $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new WebhookVerificationException('Webhook payload is not valid JSON', 0, $e);
        }
        if (!\is_array($payload)) {
            throw new WebhookVerificationException('Webhook payload is not a Druckling event');
        }
        try {
            return WebhookEvent::fromArray($payload);
        } catch (DrucklingException $e) {
            throw new WebhookVerificationException('Webhook payload is not a Druckling event', 0, $e);
        }
    }

    /**
     * Like verify() without decoding the body.
     *
     * @param array<mixed> $headers
     *
     * @throws WebhookVerificationException
     */
    public static function verifySignature(string $rawBody, array $headers, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): void
    {
        $key = self::secretKey($secret);

        $id = self::header($headers, 'webhook-id');
        $timestamp = self::header($headers, 'webhook-timestamp');
        $signatures = self::header($headers, 'webhook-signature');
        if ($id === null || $timestamp === null || $signatures === null) {
            throw new WebhookVerificationException('Missing webhook-id, webhook-timestamp or webhook-signature header');
        }
        if (preg_match('/^\d{1,15}$/', $timestamp) !== 1) {
            throw new WebhookVerificationException('Invalid webhook-timestamp header');
        }

        $sentAt = (int) $timestamp;
        $now ??= time();
        if ($now - $sentAt > $tolerance) {
            throw new WebhookVerificationException('Webhook timestamp is too old');
        }
        if ($sentAt - $now > $tolerance) {
            throw new WebhookVerificationException('Webhook timestamp is too new');
        }

        $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $rawBody, $key, true));
        foreach (preg_split('/\s+/', trim($signatures)) ?: [] as $entry) {
            $parts = explode(',', $entry, 2);
            if (\count($parts) === 2 && $parts[0] === 'v1' && hash_equals($expected, $parts[1])) {
                return;
            }
        }

        throw new WebhookVerificationException('No matching webhook signature found');
    }

    /**
     * The `webhook-signature` entry Druckling would send, e.g. to build signed requests in your tests.
     */
    public static function sign(string $secret, string $msgId, int $timestamp, string $body): string
    {
        return 'v1,' . base64_encode(hash_hmac('sha256', $msgId . '.' . $timestamp . '.' . $body, self::secretKey($secret), true));
    }

    private static function secretKey(string $secret): string
    {
        $encoded = trim($secret);
        if (str_starts_with($encoded, self::SECRET_PREFIX)) {
            $encoded = substr($encoded, \strlen(self::SECRET_PREFIX));
        }
        $padding = \strlen($encoded) % 4;
        if ($padding !== 0) {
            $encoded .= str_repeat('=', 4 - $padding);
        }
        $key = $encoded === '' ? false : base64_decode($encoded, true);
        if ($key === false || $key === '') {
            throw new WebhookVerificationException('Invalid webhook secret: expected the whsec_… value shown when the endpoint was created');
        }

        return $key;
    }

    /**
     * @param array<mixed> $headers
     */
    private static function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            $normalized = strtolower((string) $key);
            if (str_starts_with($normalized, 'http_')) {
                $normalized = str_replace('_', '-', substr($normalized, 5));
            }
            if ($normalized !== $name) {
                continue;
            }
            if (\is_array($value)) {
                $value = $value[0] ?? null;
            }

            return \is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        return null;
    }
}
