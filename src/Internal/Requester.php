<?php

declare(strict_types=1);

namespace Druckling\Internal;

use Druckling\Exception\ApiException;
use Druckling\Exception\ConflictException;
use Druckling\Exception\ConnectionException;
use Druckling\Exception\QuotaExceededException;
use Druckling\Http\Request;
use Druckling\Http\Response;
use Druckling\Http\Transport;
use Druckling\Druckling;

/**
 * Builds, sends and retries API requests. Resources call it; it is not part of the public API.
 *
 * @internal
 */
final class Requester
{
    private const IDEMPOTENT_METHODS = ['GET', 'HEAD', 'OPTIONS', 'DELETE', 'PUT'];
    private const MAX_RETRY_AFTER_SECONDS = 60.0;

    /** @var \Closure(float): void */
    private readonly \Closure $sleeper;

    /**
     * @param array<string, string> $defaultHeaders
     * @param callable(float): void $sleeper
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly float $timeout,
        private readonly int $maxRetries,
        private readonly Transport $transport,
        private readonly array $defaultHeaders,
        callable $sleeper,
    ) {
        $this->sleeper = \Closure::fromCallable($sleeper);
    }

    /**
     * @param non-empty-string $method
     * @param array<string, string|int|null> $query
     * @param array<mixed>|object|null $body
     * @param string|null $idempotencyKey Sent as `Idempotency-Key`; makes the request safe to retry.
     * @param bool $retrySafe The API deduplicates the request some other way (e.g. a key in the body).
     * @return array<mixed>
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        array|object|null $body = null,
        ?string $idempotencyKey = null,
        bool $retrySafe = false,
    ): array {
        $url = $this->baseUrl . '/v1' . $path;
        $query = array_filter($query, static fn ($value) => $value !== null);
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $headers = $this->baseHeaders('application/json');
        if ($this->apiKey !== '') {
            $headers = self::withHeader($headers, 'Authorization', 'Bearer ' . $this->apiKey);
        }
        if ($idempotencyKey !== null) {
            $headers = self::withHeader($headers, 'Idempotency-Key', $idempotencyKey);
        }
        $encoded = null;
        if ($body !== null) {
            $headers = self::withHeader($headers, 'Content-Type', 'application/json');
            $encoded = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        }

        $keyed = $retrySafe || $idempotencyKey !== null;
        $response = $this->send(new Request($method, $url, $headers, $encoded, $this->timeout), keyed: $keyed);
        if ($response->body === '') {
            return [];
        }
        try {
            $decoded = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw ApiException::invalidResponse($response);
        }
        if (!\is_array($decoded)) {
            throw ApiException::invalidResponse($response);
        }

        return $decoded;
    }

    /**
     * Fetches an absolute URL, e.g. a document's signed download link, without the API key.
     *
     * @param non-empty-string $url
     */
    public function download(string $url): string
    {
        return $this->send(new Request('GET', $url, $this->baseHeaders('*/*'), null, $this->timeout), download: true)->body;
    }

    public function sleep(float $seconds): void
    {
        ($this->sleeper)($seconds);
    }

    /** A random UUID (version 4) for an `Idempotency-Key`. */
    public static function newIdempotencyKey(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * @param bool $keyed The API deduplicates this request, so a POST may be resent too.
     */
    private function send(Request $request, bool $download = false, bool $keyed = false): Response
    {
        $idempotent = $keyed || \in_array($request->method, self::IDEMPOTENT_METHODS, true);
        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->transport->send($request);
            } catch (ConnectionException $e) {
                // A POST that may have reached the server is resent only with an idempotency key.
                if (!$idempotent || $attempt >= $this->maxRetries) {
                    throw $e;
                }
                $this->sleep(self::backoff($attempt));
                continue;
            }

            if ($response->isSuccessful()) {
                return $response;
            }

            $error = $download ? ApiException::downloadFailed($response) : ApiException::fromResponse($response);
            $delay = $attempt < $this->maxRetries ? self::retryDelay($error, $idempotent, $keyed, $attempt) : null;
            if ($delay === null) {
                throw $error;
            }
            $this->sleep($delay);
        }
    }

    private static function retryDelay(ApiException $error, bool $idempotent, bool $keyed, int $attempt): ?float
    {
        // A keyed POST answers 409 while its first attempt is still rendering; the retry then gets that document.
        $retryable = ($error->status === 429 && !$error instanceof QuotaExceededException)
            || ($idempotent && ($error->status === 408 || $error->status >= 500))
            || ($keyed && $error instanceof ConflictException && $error->errorCode === 'conflict');
        if (!$retryable) {
            return null;
        }
        if ($error->retryAfter !== null) {
            return $error->retryAfter <= self::MAX_RETRY_AFTER_SECONDS ? $error->retryAfter : null;
        }

        return self::backoff($attempt);
    }

    private static function backoff(int $attempt): float
    {
        $jitter = 0.75 + 0.25 * (mt_rand() / mt_getrandmax());

        return min(8.0, 0.5 * 2 ** $attempt) * $jitter;
    }

    /**
     * @return array<string, string>
     */
    private function baseHeaders(string $accept): array
    {
        $headers = [
            'Accept' => $accept,
            'User-Agent' => sprintf('druckling-php/%s (php %d.%d)', Druckling::VERSION, PHP_MAJOR_VERSION, PHP_MINOR_VERSION),
        ];
        foreach ($this->defaultHeaders as $name => $value) {
            $headers = self::withHeader($headers, $name, $value);
        }

        return $headers;
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private static function withHeader(array $headers, string $name, string $value): array
    {
        foreach (array_keys($headers) as $existing) {
            if (strcasecmp($existing, $name) === 0) {
                unset($headers[$existing]);
            }
        }
        $headers[$name] = $value;

        return $headers;
    }
}
