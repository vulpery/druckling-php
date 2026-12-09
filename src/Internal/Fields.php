<?php

declare(strict_types=1);

namespace Druckling\Internal;

use Druckling\Exception\DrucklingException;

/**
 * Typed reads from a decoded JSON object.
 *
 * @internal
 */
final class Fields
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(private readonly array $data, private readonly string $object)
    {
    }

    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;
        if (!\is_string($value)) {
            throw $this->unexpected($key, 'a string');
        }

        return $value;
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;
        if ($value !== null && !\is_string($value)) {
            throw $this->unexpected($key, 'a string or null');
        }

        return $value;
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->data[$key] ?? null;
        if (\is_float($value) && floor($value) === $value) {
            return (int) $value;
        }
        if ($value !== null && !\is_int($value)) {
            throw $this->unexpected($key, 'an integer or null');
        }

        return $value;
    }

    public function bool(string $key): bool
    {
        $value = $this->data[$key] ?? null;
        if (!\is_bool($value)) {
            throw $this->unexpected($key, 'a boolean');
        }

        return $value;
    }

    public function dateTime(string $key): \DateTimeImmutable
    {
        return $this->nullableDateTime($key) ?? throw $this->unexpected($key, 'an ISO 8601 timestamp');
    }

    public function nullableDateTime(string $key): ?\DateTimeImmutable
    {
        $value = $this->nullableString($key);
        if ($value === null) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw $this->unexpected($key, 'an ISO 8601 timestamp');
        }
    }

    /**
     * @return list<string>
     */
    public function stringList(string $key): array
    {
        $values = [];
        foreach ($this->array($key) as $value) {
            if (!\is_string($value)) {
                throw $this->unexpected($key, 'a list of strings');
            }
            $values[] = $value;
        }

        return $values;
    }

    /**
     * @return array<mixed>
     */
    public function array(string $key): array
    {
        return $this->nullableArray($key) ?? throw $this->unexpected($key, 'an object or array');
    }

    /**
     * @return array<mixed>|null
     */
    public function nullableArray(string $key): ?array
    {
        $value = $this->data[$key] ?? null;
        if ($value !== null && !\is_array($value)) {
            throw $this->unexpected($key, 'an object or array');
        }

        return $value;
    }

    private function unexpected(string $key, string $expected): DrucklingException
    {
        return new DrucklingException(sprintf('Unexpected Druckling API response: %s.%s should be %s', $this->object, $key, $expected));
    }
}
