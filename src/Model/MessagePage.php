<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class MessagePage
{
    /**
     * @param list<Message> $data
     * @param int $nextOffset pass as `offset` to fetch the next page
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly array $data,
        public readonly int $total,
        public readonly bool $hasMore,
        public readonly int $nextOffset,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $meta = Data::nullableObject($data, 'meta') ?? [];

        return new self(
            data: array_map(Message::fromArray(...), Data::objects($data, 'data')),
            total: Data::int($meta, 'total'),
            hasMore: Data::bool($meta, 'has_more'),
            nextOffset: Data::int($meta, 'next_offset'),
            raw: $data,
        );
    }
}
