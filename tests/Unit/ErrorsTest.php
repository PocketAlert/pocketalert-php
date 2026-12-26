<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PocketAlert\Exception\ApiException;
use PocketAlert\Exception\AuthenticationException;
use PocketAlert\Exception\BadRequestException;
use PocketAlert\Exception\ConflictException;
use PocketAlert\Exception\ConnectionException;
use PocketAlert\Exception\NotFoundException;
use PocketAlert\Exception\PermissionDeniedException;
use PocketAlert\Exception\PocketAlertException;
use PocketAlert\Exception\RateLimitException;
use PocketAlert\Exception\ServerException;
use PocketAlert\Exception\TimeoutException;
use PocketAlert\Exception\UnprocessableEntityException;
use PocketAlert\Tests\TestCase;

final class ErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, class-string<ApiException>}>
     */
    public static function statuses(): iterable
    {
        yield '400' => [400, 'Title and message are required', BadRequestException::class];
        yield '401' => [401, 'Access denied. No token provided.', AuthenticationException::class];
        yield '403' => [403, 'File upload is available only for paid plans.', PermissionDeniedException::class];
        yield '404' => [404, 'Webhook not found', NotFoundException::class];
        yield '409' => [409, 'Message already sent', ConflictException::class];
        yield '422' => [422, 'Unprocessable', UnprocessableEntityException::class];
        yield '500 record not found' => [500, 'record not found', NotFoundException::class];
        yield '500' => [500, 'Failed to create message', ServerException::class];
        yield '502' => [502, 'Bad gateway', ServerException::class];
        yield '418' => [418, 'I am a teapot', ApiException::class];
    }

    /**
     * @param class-string<ApiException> $class
     */
    #[DataProvider('statuses')]
    public function testMapsStatusToException(int $status, string $error, string $class): void
    {
        $client = $this->client([self::json(['error' => $error, 'details' => 'more'], $status, ['X-Request-Id' => 'req-1'])], maxRetries: 0);

        try {
            $client->messages->send(title: 'T', message: 'M');
            self::fail('Expected an exception');
        } catch (ApiException $e) {
            self::assertSame($class, $e::class);
            self::assertInstanceOf(PocketAlertException::class, $e);
            self::assertSame($error, $e->getMessage());
            self::assertSame($status, $e->statusCode);
            self::assertSame($status, $e->getCode());
            self::assertSame('more', $e->details);
            self::assertSame('req-1', $e->header('x-request-id'));
            self::assertSame(['req-1'], $e->headers['X-Request-Id']);
            self::assertStringContainsString($error, $e->body);
        }
    }

    public function testRateLimitExposesLimitFields(): void
    {
        $client = $this->client([self::json([
            'error' => 'Daily message limit reached (50/50).',
            'limit' => 50,
            'used' => 50,
            'resets_at' => '2026-09-25T00:00:00Z',
            'upgrade_url' => 'https://pocketalert.app/pricing',
        ], 429, ['Retry-After' => '3600'])]);

        try {
            $client->messages->send(title: 'T', message: 'M');
            self::fail('Expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame('Daily message limit reached (50/50).', $e->getMessage());
            self::assertSame(429, $e->statusCode);
            self::assertSame(50, $e->limit);
            self::assertSame(50, $e->used);
            self::assertSame('2026-09-25T00:00:00Z', $e->resetsAt);
            self::assertSame(3600, $e->retryAfter);
            self::assertSame('https://pocketalert.app/pricing', $e->upgradeUrl);
        }
    }

    public function testRateLimitWithoutBodyFields(): void
    {
        $client = $this->client([new Response(429, [], '')]);

        try {
            $client->messages->usage();
            self::fail('Expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame('Too Many Requests', $e->getMessage());
            self::assertNull($e->limit);
            self::assertNull($e->retryAfter);
        }
    }

    public function testNonJsonErrorBodyBecomesTheMessage(): void
    {
        $client = $this->client([new Response(502, ['Content-Type' => 'text/plain'], "upstream unavailable\n")], maxRetries: 0);

        $this->expectException(ServerException::class);
        $this->expectExceptionMessage('upstream unavailable');
        $client->messages->usage();
    }

    public function testEmptyErrorBodyFallsBackToStatusText(): void
    {
        $client = $this->client([new Response(403, [], '')]);

        $this->expectException(PermissionDeniedException::class);
        $this->expectExceptionMessage('Forbidden');
        $client->devices->list();
    }

    public function testRecordNotFoundIsOnlySpecialForExactMessage(): void
    {
        $client = $this->client([self::json(['error' => 'record not found: extra'], 500)], maxRetries: 0);

        $this->expectException(ServerException::class);
        $client->applications->get('app_1');
    }

    public function testConnectionFailure(): void
    {
        $client = $this->client([new ConnectException('cURL error 7: Failed to connect', new Request('GET', '/'), null, ['errno' => 7])], maxRetries: 0);

        try {
            $client->messages->usage();
            self::fail('Expected a ConnectionException');
        } catch (ConnectionException $e) {
            self::assertNotInstanceOf(TimeoutException::class, $e);
            self::assertInstanceOf(ConnectException::class, $e->getPrevious());
        }
    }

    public function testTimeout(): void
    {
        $client = $this->client([new ConnectException('cURL error 28: Operation timed out after 30001 milliseconds', new Request('GET', '/'), null, ['errno' => 28])], maxRetries: 0);

        $this->expectException(TimeoutException::class);
        $client->messages->usage();
    }

    public function testTimeoutIsAConnectionException(): void
    {
        $client = $this->client([new ConnectException('Connection timed out', new Request('POST', '/'))]);

        $this->expectException(ConnectionException::class);
        $client->messages->send(title: 'T', message: 'M');
    }

    public function testInvalidJsonInSuccessfulResponse(): void
    {
        $client = $this->client([new Response(200, [], '<html>')]);

        $this->expectException(PocketAlertException::class);
        $this->expectExceptionMessage('Invalid JSON');
        $client->messages->usage();
    }

    public function testUnexpectedResponseShape(): void
    {
        $client = $this->client([self::json('success')]);

        $this->expectException(PocketAlertException::class);
        $this->expectExceptionMessage('expected a JSON array');
        $client->devices->list();
    }
}
