<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

/**
 * Today's usage against the daily message limit (UTC day).
 */
final class MessageUsage
{
    /**
     * @param int|null $limit null when the plan is unlimited
     * @param int $rejected requests rejected today by the limit
     * @param string $resetsAt RFC 3339
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly int $used,
        public readonly ?int $limit,
        public readonly bool $unlimited,
        public readonly int $rejected,
        public readonly string $resetsAt,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            used: Data::int($data, 'used'),
            limit: Data::nullableInt($data, 'limit'),
            unlimited: Data::bool($data, 'unlimited'),
            rejected: Data::int($data, 'rejected'),
            resetsAt: Data::string($data, 'resets_at'),
            raw: $data,
        );
    }
}
