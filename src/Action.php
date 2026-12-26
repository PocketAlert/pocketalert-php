<?php

declare(strict_types=1);

namespace PocketAlert;

use PocketAlert\Internal\Data;

/**
 * A notification action button.
 */
final class Action implements \JsonSerializable
{
    /** Unknown types sent by a newer API version are kept as plain strings. */
    public readonly ActionType|string $type;

    public function __construct(
        ActionType|string $type,
        public readonly string $label,
        public readonly string $value,
    ) {
        $this->type = is_string($type) ? (ActionType::tryFrom($type) ?? $type) : $type;
    }

    public static function view(string $label, string $url): self
    {
        return new self(ActionType::View, $label, $url);
    }

    public static function copy(string $label, string $text): self
    {
        return new self(ActionType::Copy, $label, $text);
    }

    /**
     * Builds an `http` action; its value is the JSON request description the app executes.
     *
     * @param array<string, string> $headers
     */
    public static function http(
        string $label,
        string $url,
        ?string $method = null,
        array $headers = [],
        ?string $body = null,
    ): self {
        $request = ['url' => $url];
        if ($method !== null) {
            $request['method'] = $method;
        }
        if ($headers !== []) {
            $request['headers'] = $headers;
        }
        if ($body !== null) {
            $request['body'] = $body;
        }

        return new self(ActionType::Http, $label, json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Data::string($data, 'type'), Data::string($data, 'label'), Data::string($data, 'value'));
    }

    public function typeValue(): string
    {
        return $this->type instanceof ActionType ? $this->type->value : $this->type;
    }

    /**
     * @return array{type: string, label: string, value: string}
     */
    public function toArray(): array
    {
        return ['type' => $this->typeValue(), 'label' => $this->label, 'value' => $this->value];
    }

    /**
     * @return array{type: string, label: string, value: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
