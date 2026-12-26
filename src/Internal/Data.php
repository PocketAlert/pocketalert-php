<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

use PocketAlert\Exception\PocketAlertException;

/**
 * Lenient readers for decoded JSON: a missing or mistyped field yields a zero value
 * (or null for nullable readers) instead of failing, so that response models survive
 * API additions and minor shape drift.
 *
 * @internal
 */
final class Data
{
    /**
     * @param array<array-key, mixed> $data
     */
    public static function string(array $data, string $key): string
    {
        return self::nullableString($data, $key) ?? '';
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? 'true' : 'false',
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function int(array $data, string $key): int
    {
        return self::nullableInt($data, $key) ?? 0;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function nullableInt(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return match (true) {
            is_int($value) => $value,
            is_float($value) => (int) $value,
            is_string($value) && is_numeric($value) => (int) $value,
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function bool(array $data, string $key): bool
    {
        return self::nullableBool($data, $key) ?? false;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function nullableBool(array $data, string $key): ?bool
    {
        $value = $data[$key] ?? null;

        return match (true) {
            is_bool($value) => $value,
            is_int($value) => $value !== 0,
            is_string($value) => in_array(strtolower($value), ['1', 'true'], true),
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>|null
     */
    public static function nullableObject(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            return null;
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<array<string, mixed>>
     */
    public static function objects(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? self::filterObjects($value) : [];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, string>
     */
    public static function stringMap(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            return [];
        }

        $map = [];
        foreach ($value as $name => $item) {
            if (is_scalar($item)) {
                $map[(string) $name] = (string) $item;
            }
        }

        return $map;
    }

    /**
     * Narrows a decoded response body that must be a JSON object.
     *
     * @return array<string, mixed>
     */
    public static function expectObject(mixed $decoded): array
    {
        if (!is_array($decoded)) {
            throw new PocketAlertException(sprintf('Unexpected API response: expected a JSON object, got %s', get_debug_type($decoded)));
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Narrows a decoded response body that must be a JSON array of objects.
     *
     * @return list<array<string, mixed>>
     */
    public static function expectObjects(mixed $decoded): array
    {
        if (!is_array($decoded)) {
            throw new PocketAlertException(sprintf('Unexpected API response: expected a JSON array, got %s', get_debug_type($decoded)));
        }

        return self::filterObjects($decoded);
    }

    /**
     * @param array<array-key, mixed> $items
     * @return list<array<string, mixed>>
     */
    private static function filterObjects(array $items): array
    {
        $objects = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $objects[] = $item;
            }
        }

        return $objects;
    }
}
