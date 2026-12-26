<?php

declare(strict_types=1);

namespace PocketAlert\Exception;

/**
 * HTTP 429: the daily message limit is reached. Nothing was stored.
 */
final class RateLimitException extends ApiException
{
    /**
     * @param array<string, list<string>> $headers
     * @param int|null $retryAfter seconds, from the Retry-After header
     * @param string|null $resetsAt RFC 3339
     */
    public function __construct(
        string $message,
        int $statusCode = 429,
        string $body = '',
        array $headers = [],
        ?string $details = null,
        public readonly ?int $limit = null,
        public readonly ?int $used = null,
        public readonly ?string $resetsAt = null,
        public readonly ?int $retryAfter = null,
        public readonly ?string $upgradeUrl = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $body, $headers, $details, $previous);
    }
}
