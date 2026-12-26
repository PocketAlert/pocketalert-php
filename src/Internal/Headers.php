<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

/**
 * @internal
 */
final class Headers
{
    /**
     * Merges header sets case-insensitively; later sets win. PSR-7 would otherwise
     * append values whose names differ only in case (e.g. "user-agent" vs "User-Agent").
     *
     * @param array<string, string> ...$sets
     * @return array<string, string>
     */
    public static function merge(array ...$sets): array
    {
        $merged = [];
        foreach ($sets as $set) {
            foreach ($set as $name => $value) {
                $merged[strtolower($name)] = [$name, $value];
            }
        }

        $headers = [];
        foreach ($merged as [$name, $value]) {
            $headers[$name] = $value;
        }

        return $headers;
    }
}
