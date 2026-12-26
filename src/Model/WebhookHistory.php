<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class WebhookHistory
{
    /**
     * @param list<WebhookRequest> $requests newest first
     * @param int $retentionDays 0 means unlimited
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly array $requests,
        public readonly int $total,
        public readonly int $page,
        public readonly int $per,
        public readonly int $retentionDays,
        public readonly WebhookSummary $webhook,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            requests: array_map(WebhookRequest::fromArray(...), Data::objects($data, 'requests')),
            total: Data::int($data, 'total'),
            page: Data::int($data, 'page'),
            per: Data::int($data, 'per'),
            retentionDays: Data::int($data, 'retention_days'),
            webhook: WebhookSummary::fromArray(Data::nullableObject($data, 'webhook') ?? []),
            raw: $data,
        );
    }
}
