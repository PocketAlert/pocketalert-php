<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class MessageStat
{
    /**
     * @param string $date day in the account timezone, "YYYY-MM-DD"
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $date,
        public readonly int $count,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            date: Data::string($data, 'date'),
            count: Data::int($data, 'count'),
            raw: $data,
        );
    }
}
