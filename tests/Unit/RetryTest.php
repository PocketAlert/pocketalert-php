<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PocketAlert\Exception\ConnectionException;
use PocketAlert\Exception\NotFoundException;
use PocketAlert\Exception\RateLimitException;
use PocketAlert\Exception\ServerException;
use PocketAlert\Internal\RetryAfter;
use PocketAlert\Resource\Applications;
use PocketAlert\Resource\Devices;
use PocketAlert\Resource\Messages;
use PocketAlert\Tests\TestCase;

final class RetryTest extends TestCase
{
    private const USAGE = ['used' => 1, 'limit' => 50, 'unlimited' => false, 'rejected' => 0, 'resets_at' => '2026-09-25T00:00:00Z'];

    public function testGetIsRetriedOn503ThenSucceeds(): void
    {
        $messages = new Messages($this->transport([new Response(503), self::json(self::USAGE)]));

        $usage = $messages->usage();

        self::assertSame(1, $usage->used);
        self::assertCount(2, $this->history);
        self::assertCount(1, $this->sleeps);
        self::assertGreaterThanOrEqual(0.375, $this->sleeps[0]);
        self::assertLessThanOrEqual(0.625, $this->sleeps[0]);
    }

    public function testBackoffGrowsAndRetriesAreBounded(): void
    {
        $messages = new Messages($this->transport([new Response(502), new Response(504), new Response(500), self::json(self::USAGE)]));

        try {
            $messages->usage();
            self::fail('Expected a ServerException');
        } catch (ServerException $e) {
            self::assertSame(500, $e->statusCode);
        }

        self::assertCount(3, $this->history);
        self::assertCount(2, $this->sleeps);
        self::assertEqualsWithDelta(0.5, $this->sleeps[0], 0.125);
        self::assertEqualsWithDelta(1.0, $this->sleeps[1], 0.25);
    }

    public function testMaxRetriesZeroDisablesRetries(): void
    {
        $messages = new Messages($this->transport([new Response(503), self::json(self::USAGE)], maxRetries: 0));

        $this->expectException(ServerException::class);
        try {
            $messages->usage();
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    public function testPostIsNotRetriedOn503(): void
    {
        $messages = new Messages($this->transport([new Response(503), self::json(['tid' => 't1'], 201)]));

        $this->expectException(ServerException::class);
        try {
            $messages->send(title: 'T', message: 'M');
        } finally {
            self::assertCount(1, $this->history);
            self::assertSame([], $this->sleeps);
        }
    }

    public function testPostIsNotRetriedOnConnectionError(): void
    {
        $messages = new Messages($this->transport([
            new ConnectException('cURL error 7: Failed to connect', new Request('POST', '/')),
            self::json(['tid' => 't1'], 201),
        ]));

        $this->expectException(ConnectionException::class);
        try {
            $messages->send(title: 'T', message: 'M');
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    public function testPostIsRetriedOn429WithShortRetryAfterAndKeepsIdempotencyKey(): void
    {
        $messages = new Messages($this->transport([
            self::json(['error' => 'slow down'], 429, ['Retry-After' => '0']),
            self::json(['tid' => 't1', 'title' => 'T', 'message' => 'M', 'priority' => 0, 'created_at' => 'x'], 201),
        ]));

        $sent = $messages->send(title: 'T', message: 'M');

        self::assertSame('t1', $sent->tid);
        self::assertCount(2, $this->history);
        self::assertSame([0.0], $this->sleeps);
        $key = $this->request(0)->getHeaderLine('Idempotency-Key');
        self::assertNotSame('', $key);
        self::assertSame($key, $this->request(1)->getHeaderLine('Idempotency-Key'));
        self::assertSame((string) $this->request(0)->getBody(), (string) $this->request(1)->getBody());
    }

    public function testMultipartBodyIsReplayedOnRetry(): void
    {
        $messages = new Messages($this->transport([
            new Response(429, ['Retry-After' => '1']),
            self::json(['tid' => 't1'], 201),
        ]));

        $messages->send(title: 'T', message: 'M', imageFile: self::FIXTURES . '/pixel.png');

        self::assertSame([1.0], $this->sleeps);
        $first = self::multipart($this->request(0));
        $second = self::multipart($this->request(1));
        self::assertSame($first, $second);
        self::assertSame(file_get_contents(self::FIXTURES . '/pixel.png'), $second['image']['body']);
    }

    public function testNoRetryOn429WithLongRetryAfter(): void
    {
        $messages = new Messages($this->transport([
            self::json(['error' => 'Daily message limit reached', 'limit' => 50, 'used' => 50, 'resets_at' => '2026-09-25T00:00:00Z'], 429, ['Retry-After' => '3600']),
            self::json(['tid' => 't1'], 201),
        ]));

        try {
            $messages->send(title: 'T', message: 'M');
            self::fail('Expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(3600, $e->retryAfter);
        }

        self::assertCount(1, $this->history);
        self::assertSame([], $this->sleeps);
    }

    public function testNoRetryOn429WithoutRetryAfter(): void
    {
        $messages = new Messages($this->transport([new Response(429), self::json(self::USAGE)]));

        $this->expectException(RateLimitException::class);
        try {
            $messages->usage();
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    public function testRecordNotFoundIsNeverRetried(): void
    {
        $devices = new Devices($this->transport([self::json(['error' => 'record not found'], 500), self::json([])]));

        $this->expectException(NotFoundException::class);
        try {
            $devices->get('dev_1');
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function retryableStatuses(): iterable
    {
        foreach ([408, 500, 502, 503, 504] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[DataProvider('retryableStatuses')]
    public function testPutAndDeleteAreRetried(int $status): void
    {
        $applications = new Applications($this->transport([
            new Response($status),
            self::success(),
            new Response($status),
            self::success(),
        ]));

        $applications->update('app_1', name: 'CI');
        $applications->delete('app_1');

        self::assertSame(['PUT', 'PUT', 'DELETE', 'DELETE'], array_map(
            static fn(array $entry): string => $entry['request']->getMethod(),
            array_values($this->history),
        ));
        self::assertSame(['name' => 'CI'], self::jsonBody($this->request(1)));
    }

    public function testGetIsRetriedOnConnectionError(): void
    {
        $messages = new Messages($this->transport([
            new ConnectException('cURL error 28: Operation timed out', new Request('GET', '/'), null, ['errno' => 28]),
            self::json(self::USAGE),
        ]));

        self::assertSame(50, $messages->usage()->limit);
        self::assertCount(2, $this->history);
        self::assertCount(1, $this->sleeps);
    }

    public function testRetryAfterHeaderOverridesBackoffWhenShort(): void
    {
        $messages = new Messages($this->transport([new Response(503, ['Retry-After' => '2']), self::json(self::USAGE)]));

        $messages->usage();

        self::assertSame([2.0], $this->sleeps);
    }

    public function testClientErrorsAreNotRetried(): void
    {
        $messages = new Messages($this->transport([self::json(['error' => 'bad'], 400), self::json(self::USAGE)]));

        try {
            $messages->usage();
        } catch (\Throwable) {
        }

        self::assertCount(1, $this->history);
        self::assertSame([], $this->sleeps);
    }

    public function testRetryAfterParsing(): void
    {
        self::assertNull(RetryAfter::parse(''));
        self::assertSame(0.0, RetryAfter::parse('0'));
        self::assertSame(1.5, RetryAfter::parse(' 1.5 '));
        self::assertSame(0.0, RetryAfter::parse('-5'));
        self::assertSame(30.0, RetryAfter::parse('Thu, 01 Oct 2026 09:00:30 GMT', (int) strtotime('2026-10-01 09:00:00 UTC')));
        self::assertNull(RetryAfter::parse('soon'));
    }
}
