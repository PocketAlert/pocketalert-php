<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Action;
use PocketAlert\Internal\Data;

/**
 * A message accepted for immediate delivery.
 */
final class SentMessage
{
    /**
     * @param int $priority level the server resolved and plan-gated, -2..2
     * @param string|null $application application name, when one was set
     * @param string|null $device device name, when one device was targeted
     * @param list<Action> $actions
     * @param string $createdAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $title,
        public readonly string $message,
        public readonly int $priority,
        public readonly ?string $application,
        public readonly ?string $device,
        public readonly array $actions,
        public readonly ?Attachment $attachment,
        public readonly string $createdAt,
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
            title: Data::string($data, 'title'),
            message: Data::string($data, 'message'),
            priority: Data::int($data, 'priority'),
            application: Data::nullableString($data, 'application'),
            device: Data::nullableString($data, 'device'),
            actions: array_map(Action::fromArray(...), Data::objects($data, 'actions')),
            attachment: $attachment !== null ? Attachment::fromArray($attachment) : null,
            createdAt: Data::string($data, 'created_at'),
            raw: $data,
        );
    }
}
