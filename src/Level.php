<?php

declare(strict_types=1);

namespace PocketAlert;

/**
 * Delivery level of a notification. The API also accepts the integer form
 * (-2..2, see {@see Level::priority()}) and the aliases min, normal, max, urgent.
 * `Critical` bypasses Do Not Disturb and is a paid feature; free plans get `High`.
 */
enum Level: string
{
    case Silent = 'silent';
    case Low = 'low';
    case Default = 'default';
    case High = 'high';
    case Critical = 'critical';

    public static function fromPriority(int $priority): self
    {
        return self::tryFromPriority($priority)
            ?? throw new \ValueError(sprintf('Priority must be between -2 and 2, got %d', $priority));
    }

    public static function tryFromPriority(int $priority): ?self
    {
        return match ($priority) {
            -2 => self::Silent,
            -1 => self::Low,
            0 => self::Default,
            1 => self::High,
            2 => self::Critical,
            default => null,
        };
    }

    public function priority(): int
    {
        return match ($this) {
            self::Silent => -2,
            self::Low => -1,
            self::Default => 0,
            self::High => 1,
            self::Critical => 2,
        };
    }
}
