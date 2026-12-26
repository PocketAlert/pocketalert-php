<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class QuestionAnswer
{
    /**
     * @param string|null $option id of the pressed option
     * @param string|null $text text reply
     * @param bool $default true when the question expired and this is its default answer
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly ?string $option,
        public readonly ?string $label,
        public readonly ?string $text,
        public readonly bool $default = false,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            option: Data::nullableString($data, 'option'),
            label: Data::nullableString($data, 'label'),
            text: Data::nullableString($data, 'text'),
            default: Data::bool($data, 'default'),
            raw: $data,
        );
    }
}
