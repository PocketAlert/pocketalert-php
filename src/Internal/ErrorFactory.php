<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

use PocketAlert\Exception\ApiException;
use PocketAlert\Exception\AuthenticationException;
use PocketAlert\Exception\BadRequestException;
use PocketAlert\Exception\ConflictException;
use PocketAlert\Exception\NotFoundException;
use PocketAlert\Exception\PermissionDeniedException;
use PocketAlert\Exception\RateLimitException;
use PocketAlert\Exception\ServerException;
use PocketAlert\Exception\UnprocessableEntityException;
use Psr\Http\Message\ResponseInterface;

/**
 * @internal
 */
final class ErrorFactory
{
    /** The API reports most missing resources as HTTP 500 with exactly this error. */
    public const RECORD_NOT_FOUND = 'record not found';

    public static function fromResponse(ResponseInterface $response): ApiException
    {
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        $headers = self::headers($response);

        $decoded = json_decode($body, true);
        $data = is_array($decoded) ? $decoded : [];
        $error = Data::nullableString($data, 'error');
        $details = Data::nullableString($data, 'details');

        $message = match (true) {
            $error !== null && $error !== '' => $error,
            trim($body) !== '' => trim($body),
            $response->getReasonPhrase() !== '' => $response->getReasonPhrase(),
            default => sprintf('HTTP %d', $status),
        };

        if ($status === 429) {
            $retryAfter = RetryAfter::parse($response->getHeaderLine('Retry-After'));

            return new RateLimitException(
                $message,
                $status,
                $body,
                $headers,
                $details,
                limit: Data::nullableInt($data, 'limit'),
                used: Data::nullableInt($data, 'used'),
                resetsAt: Data::nullableString($data, 'resets_at'),
                retryAfter: $retryAfter === null ? null : (int) ceil($retryAfter),
                upgradeUrl: Data::nullableString($data, 'upgrade_url'),
            );
        }

        $class = match (true) {
            $status === 400 => BadRequestException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 422 => UnprocessableEntityException::class,
            $status === 500 && $error === self::RECORD_NOT_FOUND => NotFoundException::class,
            $status >= 500 => ServerException::class,
            default => ApiException::class,
        };

        return new $class($message, $status, $body, $headers, $details);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function headers(ResponseInterface $response): array
    {
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = array_values($values);
        }

        return $headers;
    }
}
