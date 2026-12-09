<?php

declare(strict_types=1);

namespace Druckling\Tests;

final class Fixtures
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function document(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'pdf_7no82AG9cHZYjpRJ',
            'object' => 'document',
            'status' => 'rendered',
            'template' => 'invoice-standard',
            'version' => 1,
            'filename' => 'INV-2041.pdf',
            'pages' => 1,
            'size_bytes' => 36033,
            'url' => 'https://files.example.com/renders/pdf_7no82AG9cHZYjpRJ.pdf?signature=test',
            'expires_at' => '2026-11-24T23:12:36.757Z',
            'error' => null,
            'einvoice' => null,
            'language' => 'en',
            'test_mode' => true,
            'created_at' => '2026-10-25T23:12:36.424Z',
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function template(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'tpl_k1GwePDum3PwFJNS',
            'object' => 'template',
            'slug' => 'invoice-standard',
            'name' => 'Invoice',
            'status' => 'published',
            'latest_version' => 1,
            'required_fields' => ['invoice.number', 'customer.name', 'line_items[].description'],
            'language' => 'en',
            'languages' => ['en', 'de'],
            'updated_at' => '2026-10-25T23:11:35.794Z',
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function webhookEndpoint(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'whe_4Fq9LmZ2xR8tKpWc',
            'object' => 'webhook_endpoint',
            'url' => 'https://example.com/hooks/druckling',
            'description' => '',
            'events' => ['document.rendered'],
            'enabled' => true,
            'test_mode' => true,
            'created_at' => '2026-10-25T23:20:00.000Z',
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function embedSession(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'emb_8Qw2kLm3nP0aB1cD',
            'object' => 'embed_session',
            'url' => 'https://druckling.app/embed/editor?session=emb_8Qw2kLm3nP0aB1cD#token=dr_embed_secret',
            'template' => 'invoice-standard',
            'permissions' => ['publish' => true, 'assistant' => false],
            'user' => ['id' => 'user_42', 'name' => 'Jane Doe'],
            'theme' => ['mode' => 'light', 'accent' => '#0f766e'],
            'status' => 'active',
            'expires_at' => '2026-10-26T10:30:00.000Z',
            'revoked_at' => null,
            'test_mode' => true,
            'created_at' => '2026-10-26T10:00:00.000Z',
        ];
    }

    /**
     * @return array{secret: string, previous_secret: string, timestamp: int, document_event: array{body: string, headers: array<string, string>}, rotation_event: array{body: string, headers: array<string, string>}, ping_event: array{body: string, headers: array<string, string>}}
     */
    public static function signedWebhooks(): array
    {
        $json = file_get_contents(__DIR__ . '/fixtures/druckling-signed-webhooks.json');
        if ($json === false) {
            throw new \RuntimeException('Missing webhook fixture');
        }
        /** @var array{secret: string, previous_secret: string, timestamp: int, document_event: array{body: string, headers: array<string, string>}, rotation_event: array{body: string, headers: array<string, string>}, ping_event: array{body: string, headers: array<string, string>}} $fixture */
        $fixture = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return $fixture;
    }
}
