<?php

declare(strict_types=1);

namespace Druckling\Http;

use Druckling\Exception\ConnectionException;
use Druckling\Exception\TimeoutException;

final class CurlTransport implements Transport
{
    private ?\CurlHandle $handle = null;

    public function __construct(private readonly float $connectTimeout = 10.0)
    {
        if (!\extension_loaded('curl')) {
            throw new ConnectionException('The curl extension is required for CurlTransport; pass a Psr18Transport instead.');
        }
    }

    public function send(Request $request): Response
    {
        // One handle per transport so curl keeps connections alive between requests.
        $handle = $this->handle ??= curl_init();
        curl_reset($handle);

        $headers = [];
        $headerLines = ['Expect:'];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $timeoutMs = max(1, (int) ceil($request->timeout * 1000));
        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeoutMs, (int) ceil($this->connectTimeout * 1000)),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $trimmed = trim($line);
                if (preg_match('#^HTTP/\S+\s+\d{3}#', $trimmed) === 1) {
                    $headers = [];
                } elseif (str_contains($trimmed, ':')) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $key = strtolower(trim($name));
                    $value = trim($value);
                    $headers[$key] = isset($headers[$key]) ? $headers[$key] . ', ' . $value : $value;
                }

                return \strlen($line);
            },
        ];
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }
        if ($request->method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }
        curl_setopt_array($handle, $options);

        $body = curl_exec($handle);
        if ($body === false) {
            $errno = curl_errno($handle);
            $message = curl_error($handle);
            if ($errno === CURLE_OPERATION_TIMEDOUT) {
                throw new TimeoutException(sprintf('Request to %s timed out after %s s', self::safeUrl($request->url), rtrim(rtrim(sprintf('%.3f', $request->timeout), '0'), '.')));
            }
            throw new ConnectionException(sprintf('Could not reach %s: %s', self::safeUrl($request->url), $message !== '' ? $message : 'curl error ' . $errno));
        }

        /** @var array<string, string> $headers */
        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $headers, \is_string($body) ? $body : '');
    }

    private static function safeUrl(string $url): string
    {
        $query = strpos($url, '?');

        return $query === false ? $url : substr($url, 0, $query);
    }
}
