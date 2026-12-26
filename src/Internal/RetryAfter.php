<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

/**
 * @internal
 */
final class RetryAfter
{
    /**
     * Parses a Retry-After header (delta-seconds or HTTP-date) into seconds.
     */
    public static function parse(string $header, ?int $now = null): ?float
    {
        $header = trim($header);
        if ($header === '') {
            return null;
        }
        if (is_numeric($header)) {
            return max(0.0, (float) $header);
        }

        $timestamp = strtotime($header);
        if ($timestamp === false) {
            return null;
        }

        return (float) max(0, $timestamp - ($now ?? time()));
    }
}
