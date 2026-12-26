<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class Webhook
{
    /**
     * @param string $url slug of the inbound URL https://p4a.me/wh/{url}
     * @param string $message template; "*" forwards the whole payload
     * @param string $actions JSON-encoded actions template, empty when none
     * @param int|null $defaultLevel returned by get() only
     * @param bool|null $isActive absent in the create() response
     * @param string $createdAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $name,
        public readonly string $url,
        public readonly string $applicationTid,
        public readonly string $deviceTid,
        public readonly string $message,
        public readonly string $actions,
        public readonly ?int $defaultLevel,
        public readonly ?bool $isActive,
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
            name: Data::string($data, 'name'),
            url: Data::string($data, 'url'),
            applicationTid: Data::string($data, 'application_tid'),
            deviceTid: Data::string($data, 'device_tid'),
            message: Data::string($data, 'message'),
            actions: Data::string($data, 'actions'),
            defaultLevel: Data::nullableInt($data, 'default_level'),
            isActive: Data::nullableBool($data, 'is_active'),
            createdAt: Data::string($data, 'created_at'),
            raw: $data,
        );
    }
}
