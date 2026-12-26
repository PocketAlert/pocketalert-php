<?php

declare(strict_types=1);

namespace PocketAlert\Exception;

/**
 * The API answered with a non-2xx status. The message is the `error` field of the
 * JSON body when present, else the raw body or the HTTP status text.
 */
class ApiException extends PocketAlertException
{
    /**
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly string $body = '',
        public readonly array $headers = [],
        public readonly ?string $details = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $values) {
            if (strcasecmp($key, $name) === 0) {
                return implode(', ', $values);
            }
        }

        return null;
    }
}
