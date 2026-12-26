<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use PocketAlert\Exception\ApiException;
use PocketAlert\Exception\ConnectionException;
use PocketAlert\Exception\NotFoundException;
use PocketAlert\Exception\PocketAlertException;
use PocketAlert\Exception\TimeoutException;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends requests with auth headers, retries and error mapping.
 *
 * @internal
 */
final class Transport
{
    /** POST is excluded: POST /v1/messages is not idempotent server-side yet, a retry could deliver a duplicate push. */
    private const RETRYABLE_METHODS = ['GET', 'PUT', 'DELETE'];

    private const RETRYABLE_STATUSES = [408, 500, 502, 503, 504];

    /** A longer Retry-After means the daily limit, which resets in hours: surface it instead of blocking. */
    private const MAX_RETRY_AFTER = 60.0;

    private const CURLE_OPERATION_TIMEDOUT = 28;

    /** @var \Closure(float): void */
    private readonly \Closure $sleeper;

    /**
     * @param array<string, string> $headers sent with every request
     * @param (\Closure(float): void)|null $sleeper receives the delay in seconds before a retry
     */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $baseUrl,
        private readonly array $headers,
        public readonly float $timeout,
        private readonly int $maxRetries,
        ?\Closure $sleeper = null,
    ) {
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1_000_000));
            }
        };
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<string, string> $headers
     * @param float|null $timeout seconds per attempt, replacing the client default (long-polls need more)
     * @param int|null $maxRetries replaces the client default
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?RequestBody $body = null,
        array $headers = [],
        ?float $timeout = null,
        ?int $maxRetries = null,
    ): mixed {
        $response = $this->send($method, $path, $query, $body, $headers, $timeout, $maxRetries);
        $raw = (string) $response->getBody();
        if (trim($raw) === '') {
            return null;
        }

        try {
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new PocketAlertException(
                sprintf('Invalid JSON in API response (HTTP %d): %s', $response->getStatusCode(), substr($raw, 0, 200)),
                0,
                $e,
            );
        }
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<string, string> $headers
     * @param float|null $timeout seconds per attempt, replacing the client default
     * @param int|null $maxRetries replaces the client default
     */
    public function send(
        string $method,
        string $path,
        array $query = [],
        ?RequestBody $body = null,
        array $headers = [],
        ?float $timeout = null,
        ?int $maxRetries = null,
    ): ResponseInterface {
        $method = strtoupper($method);
        $timeout ??= $this->timeout;
        $maxRetries ??= $this->maxRetries;
        $uri = $this->baseUrl . $path;
        $query = array_filter($query, static fn($value): bool => $value !== null);
        if ($query !== []) {
            $uri .= '?' . http_build_query(array_map(self::queryValue(...), $query), '', '&', PHP_QUERY_RFC3986);
        }

        $extra = $body !== null ? ['Content-Type' => $body->contentType()] : [];
        $headers = Headers::merge($this->headers, $headers, $extra);

        for ($attempt = 0; ; $attempt++) {
            $request = new Request($method, $uri, $headers, $body?->stream());

            try {
                $response = $this->http->send($request, [
                    RequestOptions::TIMEOUT => $timeout,
                    RequestOptions::HTTP_ERRORS => false,
                ]);
            } catch (BadResponseException $e) {
                $response = $e->getResponse();
            } catch (GuzzleException $e) {
                $error = self::connectionError($e);
                if ($attempt < $maxRetries && in_array($method, self::RETRYABLE_METHODS, true)) {
                    ($this->sleeper)($this->backoff($attempt));

                    continue;
                }

                throw $error;
            }

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return $response;
            }

            $error = ErrorFactory::fromResponse($response);
            $delay = $attempt < $maxRetries ? $this->retryDelay($method, $response, $error, $attempt) : null;
            if ($delay === null) {
                throw $error;
            }

            ($this->sleeper)($delay);
        }
    }

    private function retryDelay(string $method, ResponseInterface $response, ApiException $error, int $attempt): ?float
    {
        $retryAfter = RetryAfter::parse($response->getHeaderLine('Retry-After'));
        $usableRetryAfter = $retryAfter !== null && $retryAfter <= self::MAX_RETRY_AFTER ? $retryAfter : null;
        $status = $response->getStatusCode();

        if ($status === 429) {
            return $usableRetryAfter;
        }

        if (
            $error instanceof NotFoundException
            || !in_array($status, self::RETRYABLE_STATUSES, true)
            || !in_array($method, self::RETRYABLE_METHODS, true)
        ) {
            return null;
        }

        return $usableRetryAfter ?? $this->backoff($attempt);
    }

    private function backoff(int $attempt): float
    {
        $base = min(0.5 * 2 ** $attempt, 8.0);
        $jitter = 0.75 + (mt_rand() / mt_getrandmax()) * 0.5;

        return $base * $jitter;
    }

    private static function connectionError(GuzzleException $e): ConnectionException
    {
        $context = $e instanceof RequestException || $e instanceof ConnectException ? $e->getHandlerContext() : [];
        $timedOut = ($context['errno'] ?? null) === self::CURLE_OPERATION_TIMEDOUT
            || stripos($e->getMessage(), 'timed out') !== false;

        return $timedOut
            ? new TimeoutException('Request timed out: ' . $e->getMessage(), 0, $e)
            : new ConnectionException('Connection error: ' . $e->getMessage(), 0, $e);
    }

    private static function queryValue(string|int|float|bool $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        };
    }
}
