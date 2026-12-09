<?php

declare(strict_types=1);

namespace Druckling;

use Druckling\Exception\DrucklingException;
use Druckling\Http\CurlTransport;
use Druckling\Http\Transport;
use Druckling\Internal\Requester;
use Druckling\Model\TrialKey;
use Druckling\Resource\Documents;
use Druckling\Resource\EmbedSessions;
use Druckling\Resource\Events;
use Druckling\Resource\Templates;
use Druckling\Resource\WebhookEndpoints;

final class Druckling
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://druckling.app';

    public readonly Documents $documents;
    public readonly EmbedSessions $embedSessions;
    public readonly Events $events;
    public readonly Templates $templates;
    public readonly WebhookEndpoints $webhookEndpoints;

    private readonly string $apiKey;
    private readonly string $baseUrl;
    private readonly Transport $transport;
    /** @var \Closure(float): void */
    private readonly \Closure $sleeper;

    /**
     * @param string|null $apiKey `dr_test_…` or `dr_live_…`; defaults to the DRUCKLING_API_KEY environment variable.
     * @param string|null $baseUrl Defaults to DRUCKLING_BASE_URL, then https://druckling.app. A trailing `/v1` is fine.
     * @param float $timeout Seconds per attempt; synchronous renders count towards it.
     * @param int $maxRetries Retries for rate limits, and for 5xx/network errors on GET and DELETE.
     * @param array<string, string> $defaultHeaders Sent with every API request.
     * @param (callable(float): void)|null $sleeper Waits between retries and polls; replace it in tests.
     */
    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        private readonly float $timeout = 60.0,
        private readonly int $maxRetries = 2,
        ?Transport $transport = null,
        private readonly array $defaultHeaders = [],
        ?callable $sleeper = null,
    ) {
        $apiKey ??= self::env('DRUCKLING_API_KEY');
        if ($apiKey === null || trim($apiKey) === '') {
            throw new DrucklingException('Missing Druckling API key: pass apiKey or set the DRUCKLING_API_KEY environment variable.');
        }
        if ($timeout <= 0) {
            throw new DrucklingException('timeout must be greater than 0 seconds.');
        }
        if ($maxRetries < 0) {
            throw new DrucklingException('maxRetries must be 0 or more.');
        }

        $this->apiKey = trim($apiKey);
        $this->baseUrl = self::normalizeBaseUrl($baseUrl ?? self::env('DRUCKLING_BASE_URL') ?? self::DEFAULT_BASE_URL);
        $this->transport = $transport ?? new CurlTransport();
        $this->sleeper = \Closure::fromCallable($sleeper ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1_000_000));
            }
        });

        $requester = new Requester($this->apiKey, $this->baseUrl, $timeout, $maxRetries, $this->transport, $defaultHeaders, $this->sleeper);
        $this->documents = new Documents($requester);
        $this->embedSessions = new EmbedSessions($requester);
        $this->events = new Events($requester);
        $this->templates = new Templates($requester);
        $this->webhookEndpoints = new WebhookEndpoints($requester);
    }

    /**
     * A copy of this client with other timeout or retry settings, sharing its transport.
     */
    /**
     * Starts a trial for someone without a Druckling account (`POST /v1/trial_keys`); no API key needed.
     * Returns a `dr_test_…` key with full access for 7 days and 100 documents, with a "Druckling trial"
     * watermark on every page, until the person claims the workspace from the email Druckling sends them.
     * Ask the person before using their address. Not retried: a refused trial (one per address a week,
     * a few per network a day) doesn't succeed on a retry.
     *
     *     $trial = Druckling::startTrial('ada@example.com');
     *     $druckling = new Druckling($trial->key);
     */
    public static function startTrial(string $email, ?string $baseUrl = null, float $timeout = 60.0, ?Transport $transport = null): TrialKey
    {
        $requester = new Requester(
            '',
            self::normalizeBaseUrl($baseUrl ?? self::env('DRUCKLING_BASE_URL') ?? self::DEFAULT_BASE_URL),
            $timeout,
            0,
            $transport ?? new CurlTransport(),
            [],
            static function (float $seconds): void {
            },
        );

        return TrialKey::fromArray($requester->request('POST', '/trial_keys', body: ['email' => $email]));
    }

    public function withOptions(?float $timeout = null, ?int $maxRetries = null): self
    {
        return new self(
            apiKey: $this->apiKey,
            baseUrl: $this->baseUrl,
            timeout: $timeout ?? $this->timeout,
            maxRetries: $maxRetries ?? $this->maxRetries,
            transport: $this->transport,
            defaultHeaders: $this->defaultHeaders,
            sleeper: $this->sleeper,
        );
    }

    /**
     * The normalised base URL, without `/v1`.
     */
    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function isTestMode(): bool
    {
        return str_starts_with($this->apiKey, 'dr_test_');
    }

    private static function normalizeBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        if (str_ends_with(strtolower($url), '/v1')) {
            $url = rtrim(substr($url, 0, -3), '/');
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!\in_array(\is_string($scheme) ? strtolower($scheme) : null, ['http', 'https'], true) || parse_url($url, PHP_URL_HOST) === null) {
            throw new DrucklingException(sprintf('Invalid Druckling base URL "%s"; expected e.g. %s', $url, self::DEFAULT_BASE_URL));
        }

        return $url;
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        }

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
