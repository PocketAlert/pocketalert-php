<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

use PocketAlert\Action;
use PocketAlert\ActionType;
use PocketAlert\Level;
use PocketAlert\QuestionOption;

/**
 * Converts idiomatic PHP arguments into wire values.
 *
 * @internal
 */
final class Params
{
    /**
     * Builds a path, URL-encoding each TID.
     */
    public static function path(string $format, string ...$tids): string
    {
        foreach ($tids as $tid) {
            if (trim($tid) === '') {
                throw new \InvalidArgumentException('A resource TID must be a non-empty string');
            }
            // URL normalization drops dot segments, so such a TID would address the whole collection.
            if ($tid === '.' || $tid === '..') {
                throw new \InvalidArgumentException(sprintf('"%s" is not a valid TID', $tid));
            }
        }

        return vsprintf($format, array_map(rawurlencode(...), $tids));
    }

    /**
     * Drops null values so omitted arguments are not sent.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function compact(array $values): array
    {
        return array_filter($values, static fn(mixed $value): bool => $value !== null);
    }

    public static function level(Level|string|int $level): string|int
    {
        return match (true) {
            $level instanceof Level => $level->value,
            is_int($level) => self::priority($level),
            default => $level,
        };
    }

    public static function priority(Level|int $level): int
    {
        if ($level instanceof Level) {
            return $level->priority();
        }
        if ($level < -2 || $level > 2) {
            throw new \InvalidArgumentException(sprintf('Level must be between -2 and 2, got %d', $level));
        }

        return $level;
    }

    /**
     * @param array<array-key, mixed> $actions
     * @return list<array{type: string, label: string, value: string}>
     */
    public static function actions(array $actions): array
    {
        $normalized = [];
        foreach ($actions as $index => $action) {
            if ($action instanceof Action) {
                $normalized[] = $action->toArray();

                continue;
            }

            if (!is_array($action)) {
                throw new \InvalidArgumentException(sprintf('actions[%s] must be an %s or an array, got %s', $index, Action::class, get_debug_type($action)));
            }

            $type = $action['type'] ?? null;
            if ($type instanceof ActionType) {
                $type = $type->value;
            }
            $label = $action['label'] ?? null;
            $value = $action['value'] ?? null;
            if (!is_string($type) || !is_string($label) || !is_string($value)) {
                throw new \InvalidArgumentException(sprintf('actions[%s] needs string "type", "label" and "value" keys', $index));
            }

            $normalized[] = ['type' => $type, 'label' => $label, 'value' => $value];
        }

        return $normalized;
    }

    public static function sendAt(\DateTimeInterface|string|int $sendAt): string|int
    {
        return $sendAt instanceof \DateTimeInterface ? $sendAt->format(\DATE_ATOM) : $sendAt;
    }

    /**
     * The API reads delay as a string only ("30m", "2h", or bare seconds).
     */
    public static function delay(\DateInterval|string|int $delay): string
    {
        if ($delay instanceof \DateInterval) {
            $now = new \DateTimeImmutable('@0');

            return (string) $now->add($delay)->getTimestamp();
        }

        return (string) $delay;
    }

    /**
     * @param array<array-key, mixed> $options
     * @return list<string|array{label: string, id?: string, auth?: bool, destructive?: bool}>
     */
    public static function questionOptions(array $options): array
    {
        $normalized = [];
        foreach ($options as $index => $option) {
            if (is_string($option)) {
                $normalized[] = $option;

                continue;
            }
            if (is_array($option)) {
                if (!is_string($option['label'] ?? null)) {
                    throw new \InvalidArgumentException(sprintf('options[%s] needs a string "label" key', $index));
                }
                $option = QuestionOption::fromArray($option);
            }
            if (!$option instanceof QuestionOption) {
                throw new \InvalidArgumentException(sprintf('options[%s] must be a string, a %s or an array, got %s', $index, QuestionOption::class, get_debug_type($option)));
            }

            $normalized[] = $option->toArray();
        }

        return $normalized;
    }

    public static function seconds(\DateInterval|int $duration): int
    {
        if ($duration instanceof \DateInterval) {
            return (new \DateTimeImmutable('@0'))->add($duration)->getTimestamp();
        }

        return $duration;
    }

    public static function json(mixed $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Value cannot be encoded as JSON: ' . $e->getMessage(), 0, $e);
        }
    }
}
