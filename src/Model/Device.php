<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class Device
{
    /**
     * @param string $createdAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $serialNumber,
        public readonly string $name,
        public readonly bool $isActive,
        public readonly string $createdAt,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            tid: Data::string($data, 'tid'),
            serialNumber: Data::string($data, 'serial_number'),
            name: Data::string($data, 'name'),
            isActive: Data::bool($data, 'is_active'),
            createdAt: Data::string($data, 'created_at'),
            raw: $data,
        );
    }
}
