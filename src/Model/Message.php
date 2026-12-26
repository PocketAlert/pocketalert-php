<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Action;
use PocketAlert\Internal\Data;

final class Message
{
    /**
     * @param string $application application name, empty when none
     * @param string $device device name, "All devices", or empty
     * @param int $priority resolved level, -2..2 (see {@see \PocketAlert\Level::fromPriority()})
     * @param list<Action> $actions
     * @param string $createdAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param MessageQuestion|null $question only on messages created by questions->create() or ask()
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $title,
        public readonly string $message,
        public readonly string $application,
        public readonly string $device,
        public readonly bool $isRead,
        public readonly int $priority,
        public readonly bool $wasScheduled,
        public readonly array $actions,
        public readonly ?Attachment $attachment,
        public readonly string $createdAt,
        public readonly ?MessageQuestion $question = null,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $attachment = Data::nullableObject($data, 'attachment');
        $question = Data::nullableObject($data, 'question');

        return new self(
            tid: Data::string($data, 'tid'),
            title: Data::string($data, 'title'),
            message: Data::string($data, 'message'),
            application: Data::string($data, 'application'),
            device: Data::string($data, 'device'),
            isRead: Data::bool($data, 'is_read'),
            priority: Data::int($data, 'priority'),
            wasScheduled: Data::bool($data, 'was_scheduled'),
            actions: array_map(Action::fromArray(...), Data::objects($data, 'actions')),
            attachment: $attachment !== null ? Attachment::fromArray($attachment) : null,
            createdAt: Data::string($data, 'created_at'),
            question: $question !== null ? MessageQuestion::fromArray($question) : null,
            raw: $data,
        );
    }
}
