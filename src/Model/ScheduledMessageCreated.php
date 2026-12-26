<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Action;
use PocketAlert\Internal\Data;

/**
 * A message stored for delayed delivery (send() with sendAt or delay in the future).
 */
final class ScheduledMessageCreated
{
    /**
     * @param string $status always "pending" on creation
     * @param int $priority level the server resolved and plan-gated, -2..2
     * @param string $deliverAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param string $deliverAtUtc RFC 3339
     * @param string $tz account timezone, e.g. "Europe/Berlin"
     * @param list<Action> $actions
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly bool $scheduled,
        public readonly string $status,
        public readonly string $title,
        public readonly string $message,
        public readonly int $priority,
        public readonly string $deliverAt,
        public readonly string $deliverAtUtc,
        public readonly string $tz,
        public readonly ?string $application,
        public readonly ?string $device,
        public readonly array $actions,
        public readonly ?Attachment $attachment,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $attachment = Data::nullableObject($data, 'attachment');

        return new self(
            tid: Data::string($data, 'tid'),
            scheduled: Data::bool($data, 'scheduled'),
            status: Data::string($data, 'status'),
            title: Data::string($data, 'title'),
            message: Data::string($data, 'message'),
            priority: Data::int($data, 'priority'),
            deliverAt: Data::string($data, 'deliver_at'),
            deliverAtUtc: Data::string($data, 'deliver_at_utc'),
            tz: Data::string($data, 'tz'),
            application: Data::nullableString($data, 'application'),
            device: Data::nullableString($data, 'device'),
            actions: array_map(Action::fromArray(...), Data::objects($data, 'actions')),
            attachment: $attachment !== null ? Attachment::fromArray($attachment) : null,
            raw: $data,
        );
    }
}
