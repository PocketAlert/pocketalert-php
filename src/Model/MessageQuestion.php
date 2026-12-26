<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;
use PocketAlert\QuestionStatus;

/**
 * Outcome of the question a message carries. Read it from here, not from the message text:
 * whoever sends a message writes its text.
 */
final class MessageQuestion
{
    /**
     * @param string $tid question TID, for questions->get()
     * @param string $status pending, answered, expired or cancelled (see {@see QuestionStatus})
     * @param QuestionAnswer|null $answer null while pending, and when it expired without a default
     * @param string|null $answeredAt RFC 3339
     * @param string $expiresAt RFC 3339
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $status,
        public readonly ?QuestionAnswer $answer,
        public readonly ?string $answeredAt,
        public readonly string $expiresAt,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $answer = Data::nullableObject($data, 'answer');

        return new self(
            tid: Data::string($data, 'tid'),
            status: Data::string($data, 'status'),
            answer: $answer !== null ? QuestionAnswer::fromArray($answer) : null,
            answeredAt: Data::nullableString($data, 'answered_at'),
            expiresAt: Data::string($data, 'expires_at'),
            raw: $data,
        );
    }

    /**
     * Null for a status this SDK version does not know.
     */
    public function statusEnum(): ?QuestionStatus
    {
        return QuestionStatus::tryFrom($this->status);
    }
}
