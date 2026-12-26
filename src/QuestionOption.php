<?php

declare(strict_types=1);

namespace PocketAlert;

use PocketAlert\Internal\Data;

/**
 * A button of a question. The pressed option's id is returned as `answer->option`.
 */
final class QuestionOption implements \JsonSerializable
{
    /**
     * @param string|null $id returned as the answer; the server defaults it to the label
     * @param bool|null $auth require unlocking the phone to press it
     * @param bool|null $destructive show the button in red
     */
    public function __construct(
        public readonly string $label,
        public readonly ?string $id = null,
        public readonly ?bool $auth = null,
        public readonly ?bool $destructive = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            label: Data::string($data, 'label'),
            id: Data::nullableString($data, 'id'),
            auth: Data::nullableBool($data, 'auth'),
            destructive: Data::nullableBool($data, 'destructive'),
        );
    }

    /**
     * @return array{label: string, id?: string, auth?: bool, destructive?: bool}
     */
    public function toArray(): array
    {
        $data = ['label' => $this->label];
        if ($this->id !== null) {
            $data['id'] = $this->id;
        }
        if ($this->auth !== null) {
            $data['auth'] = $this->auth;
        }
        if ($this->destructive !== null) {
            $data['destructive'] = $this->destructive;
        }

        return $data;
    }

    /**
     * @return array{label: string, id?: string, auth?: bool, destructive?: bool}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
