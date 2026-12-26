<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class WebhookSummary
{
    /**
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $name,
        public readonly string $url,
        public readonly bool $isActive,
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
            url: Data::string($data, 'url'),
            isActive: Data::bool($data, 'is_active'),
            raw: $data,
        );
    }
}
