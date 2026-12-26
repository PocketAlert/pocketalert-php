<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class Application
{
    /**
     * @param string $color hex color, e.g. "#FF5733"
     * @param string $createdAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param int|null $defaultLevel level (-2..2) used when neither the message nor its webhook sets one
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $name,
        public readonly string $color,
        public readonly bool $isActive,
        public readonly string $createdAt,
        public readonly ?int $defaultLevel = null,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            tid: Data::string($data, 'tid'),
            name: Data::string($data, 'name'),
            color: Data::string($data, 'color'),
            isActive: Data::bool($data, 'is_active'),
            createdAt: Data::string($data, 'created_at'),
            defaultLevel: Data::nullableInt($data, 'default_level'),
            raw: $data,
        );
    }
}
