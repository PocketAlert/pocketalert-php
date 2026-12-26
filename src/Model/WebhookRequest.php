<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

/**
 * An inbound request recorded for a webhook.
 */
final class WebhookRequest
{
    /**
     * @param array<string, string> $headers
     * @param string $status "success" or "error"
     * @param int|null $priority resolved level, when a message was created
     * @param string $createdAt display time "DD.MM.YYYY HH:MM:SS" in the account timezone
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly int $id,
        public readonly string $method,
        public readonly string $sourceIp,
        public readonly string $contentType,
        public readonly string $query,
        public readonly array $headers,
        public readonly string $body,
        public readonly int $size,
        public readonly string $status,
        public readonly string $errorCode,
        public readonly string $renderedMessage,
        public readonly string $messageTid,
        public readonly ?int $priority,
        public readonly int $durationMs,
        public readonly string $createdAt,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::int($data, 'id'),
            method: Data::string($data, 'method'),
            sourceIp: Data::string($data, 'source_ip'),
            contentType: Data::string($data, 'content_type'),
            query: Data::string($data, 'query'),
            headers: Data::stringMap($data, 'headers'),
            body: Data::string($data, 'body'),
            size: Data::int($data, 'size'),
            status: Data::string($data, 'status'),
            errorCode: Data::string($data, 'error_code'),
            renderedMessage: Data::string($data, 'rendered_message'),
            messageTid: Data::string($data, 'message_tid'),
            priority: Data::nullableInt($data, 'priority'),
            durationMs: Data::int($data, 'duration_ms'),
            createdAt: Data::string($data, 'created_at'),
            raw: $data,
        );
    }
}
