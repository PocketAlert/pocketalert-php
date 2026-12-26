<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Action;
use PocketAlert\Internal\Data;

final class ScheduledMessage
{
    /**
     * @param int $priority level -2..2
     * @param string $status pending, sending, sent, canceled or failed (see {@see \PocketAlert\ScheduledStatus})
     * @param string $deliverAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param string $deliverAtUtc RFC 3339
     * @param string $application application name, empty when none
     * @param string $device device name, "All devices", or empty
     * @param list<Action> $actions
     * @param string $createdAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $title,
        public readonly string $message,
        public readonly int $priority,
        public readonly string $status,
        public readonly string $deliverAt,
        public readonly string $deliverAtUtc,
        public readonly string $tz,
        public readonly string $application,
        public readonly string $device,
        public readonly array $actions,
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
            title: Data::string($data, 'title'),
            message: Data::string($data, 'message'),
            priority: Data::int($data, 'priority'),
            status: Data::string($data, 'status'),
            deliverAt: Data::string($data, 'deliver_at'),
            deliverAtUtc: Data::string($data, 'deliver_at_utc'),
            tz: Data::string($data, 'tz'),
            application: Data::string($data, 'application'),
            device: Data::string($data, 'device'),
            actions: array_map(Action::fromArray(...), Data::objects($data, 'actions')),
            createdAt: Data::string($data, 'created_at'),
            raw: $data,
        );
    }
}
