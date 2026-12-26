<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;
use PocketAlert\QuestionOption;
use PocketAlert\QuestionStatus;

final class Question
{
    /**
     * @param string $status pending, answered, expired or cancelled (see {@see QuestionStatus})
     * @param list<QuestionOption> $options the buttons shown, with their ids
     * @param string|null $defaultAnswer option id reported as the answer if the question expires
     * @param QuestionAnswer|null $answer null while pending, and when it expired without a default
     * @param string|null $answeredAt RFC 3339
     * @param string $expiresAt RFC 3339
     * @param string $createdAt RFC 3339
     * @param string $messageTid the push message carrying the question
     * @param string|null $callbackSecret only in the create response, when a callback URL was given
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $status,
        public readonly string $question,
        public readonly array $options,
        public readonly bool $allowText,
        public readonly ?string $defaultAnswer,
        public readonly ?QuestionAnswer $answer,
        public readonly ?string $answeredAt,
        public readonly string $expiresAt,
        public readonly string $createdAt,
        public readonly string $messageTid,
        public readonly ?string $callbackSecret = null,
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
            question: Data::string($data, 'question'),
            options: array_map(QuestionOption::fromArray(...), Data::objects($data, 'options')),
            allowText: Data::bool($data, 'allow_text'),
            defaultAnswer: Data::nullableString($data, 'default_answer'),
            answer: $answer !== null ? QuestionAnswer::fromArray($answer) : null,
            answeredAt: Data::nullableString($data, 'answered_at'),
            expiresAt: Data::string($data, 'expires_at'),
            createdAt: Data::string($data, 'created_at'),
            messageTid: Data::string($data, 'message_tid'),
            callbackSecret: Data::nullableString($data, 'callback_secret'),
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

    public function isPending(): bool
    {
        return $this->status === QuestionStatus::Pending->value;
    }
}
