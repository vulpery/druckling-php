<?php

declare(strict_types=1);

namespace Druckling\Exception;

use Druckling\Http\Response;

/**
 * The API answered with a non-2xx status. `getCode()` returns the HTTP status;
 * `$errorCode` is Druckling's machine-readable code, e.g. `schema_validation_failed`.
 */
class ApiException extends DrucklingException
{
    /**
     * @param list<FieldError> $errors
     * @param array<mixed>|string|null $body
     * @param array<string, string> $headers
     */
    final public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        public readonly ?string $field = null,
        public readonly array $errors = [],
        public readonly ?string $documentId = null,
        public readonly ?float $retryAfter = null,
        public readonly ?string $requestId = null,
        public readonly array|string|null $body = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function fromResponse(Response $response): self
    {
        $body = self::decode($response->body);
        $json = \is_array($body) ? $body : [];
        $data = isset($json['data']) && \is_array($json['data']) ? $json['data'] : [];

        $code = 'unknown';
        if (isset($data['code']) && \is_string($data['code']) && $data['code'] !== '') {
            $code = $data['code'];
        } elseif (isset($json['code']) && \is_string($json['code']) && $json['code'] !== '') {
            $code = strtolower($json['code']);
        }

        $message = isset($json['message']) && \is_string($json['message']) && $json['message'] !== ''
            ? $json['message']
            : sprintf('Druckling API responded with HTTP %d', $response->status);

        $class = self::classFor($code, $response->status);

        return new $class(
            $message,
            $response->status,
            $code,
            isset($data['field']) && \is_string($data['field']) ? $data['field'] : null,
            self::fieldErrors($data),
            isset($data['documentId']) && \is_string($data['documentId']) ? $data['documentId'] : null,
            self::retryAfter($response->header('retry-after')),
            $response->header('x-vercel-id') ?? $response->header('x-request-id'),
            $body,
            $response->headers,
        );
    }

    /** A document's signed download URL answered with a non-2xx status. */
    public static function downloadFailed(Response $response): self
    {
        return new self(
            sprintf('Downloading the document failed with HTTP %d', $response->status),
            $response->status,
            'download_failed',
            retryAfter: self::retryAfter($response->header('retry-after')),
            body: $response->body,
            headers: $response->headers,
        );
    }

    /** A 2xx answer whose body isn't a JSON object, e.g. a proxy's login page. */
    public static function invalidResponse(Response $response): self
    {
        return new self(
            "Druckling API returned a response that isn't JSON",
            $response->status,
            'invalid_response',
            requestId: $response->header('x-vercel-id') ?? $response->header('x-request-id'),
            body: $response->body,
            headers: $response->headers,
        );
    }

    /**
     * @return class-string<ApiException>
     */
    private static function classFor(string $code, int $status): string
    {
        return match (true) {
            $code === 'unauthorized' => AuthenticationException::class,
            $code === 'forbidden' => PermissionDeniedException::class,
            $code === 'not_found' => NotFoundException::class,
            \in_array($code, ['conflict', 'stale_revision', 'invalid_state'], true) => ConflictException::class,
            \in_array($code, ['validation_failed', 'schema_validation_failed'], true) => ValidationException::class,
            \in_array($code, ['render_failed', 'render_timeout'], true) => RenderException::class,
            $code === 'quota_exceeded' => QuotaExceededException::class,
            $code === 'rate_limited' => RateLimitException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 400, $status === 422 => ValidationException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => self::class,
        };
    }

    /**
     * @param array<mixed> $data
     * @return list<FieldError>
     */
    private static function fieldErrors(array $data): array
    {
        $errors = [];
        if (isset($data['errors']) && \is_array($data['errors'])) {
            foreach ($data['errors'] as $error) {
                if (\is_array($error) && isset($error['field'], $error['message']) && \is_string($error['field']) && \is_string($error['message'])) {
                    $rule = isset($error['rule']) && \is_string($error['rule']) ? $error['rule'] : null;
                    $errors[] = new FieldError($error['field'], $error['message'], $rule);
                }
            }
        } elseif (isset($data['issues']) && \is_array($data['issues'])) {
            foreach ($data['issues'] as $issue) {
                if (!\is_array($issue) || !isset($issue['message']) || !\is_string($issue['message'])) {
                    continue;
                }
                $path = [];
                foreach (\is_array($issue['path'] ?? null) ? $issue['path'] : [] as $segment) {
                    if (\is_string($segment) || \is_int($segment)) {
                        $path[] = (string) $segment;
                    }
                }
                $errors[] = new FieldError($path === [] ? '(root)' : implode('.', $path), $issue['message']);
            }
        }

        return $errors;
    }

    private static function retryAfter(?string $header): ?float
    {
        if ($header === null || trim($header) === '') {
            return null;
        }
        $header = trim($header);
        if (is_numeric($header)) {
            return max(0.0, (float) $header);
        }
        $date = strtotime($header);

        return $date === false ? null : max(0.0, (float) ($date - time()));
    }

    /**
     * @return array<mixed>|string|null
     */
    private static function decode(string $body): array|string|null
    {
        if ($body === '') {
            return null;
        }
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return $body;
        }

        return \is_array($decoded) ? $decoded : $body;
    }
}
