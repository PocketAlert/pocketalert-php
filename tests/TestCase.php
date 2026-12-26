<?php

declare(strict_types=1);

namespace PocketAlert\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PocketAlert\Client;
use PocketAlert\Internal\Transport;
use Psr\Http\Message\RequestInterface;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const FIXTURES = __DIR__ . '/Fixtures';

    /** @var array<int, array{request: RequestInterface, response: mixed, error: mixed, options: array<string, mixed>}> */
    protected array $history = [];

    /** @var list<float> */
    protected array $sleeps = [];

    /**
     * @param list<mixed> $queue responses or throwables, in order
     * @param mixed ...$options named Client constructor arguments
     */
    protected function client(array $queue, mixed ...$options): Client
    {
        return new Client(...['apiKey' => 'test-key', 'httpClient' => $this->guzzle($queue), ...$options]);
    }

    /**
     * A transport whose retries record the delay instead of sleeping.
     *
     * @param list<mixed> $queue
     */
    protected function transport(array $queue, int $maxRetries = 2): Transport
    {
        $this->sleeps = [];

        return new Transport(
            $this->guzzle($queue),
            'https://api.test',
            ['Token' => 'test-key', 'Accept' => 'application/json'],
            30.0,
            $maxRetries,
            function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        );
    }

    /**
     * @param list<mixed> $queue
     */
    protected function guzzle(array $queue): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack]);
    }

    /**
     * @param array<string, string> $headers
     */
    protected static function json(mixed $body, int $status = 200, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, JSON_THROW_ON_ERROR));
    }

    protected static function success(): Response
    {
        return self::json(['data' => 'success']);
    }

    protected function request(int $index = -1): RequestInterface
    {
        $entries = array_values($this->history);
        $entry = $index < 0 ? $entries[count($entries) + $index] : $entries[$index];

        return $entry['request'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function requestOptions(int $index = -1): array
    {
        $entries = array_values($this->history);

        return ($index < 0 ? $entries[count($entries) + $index] : $entries[$index])['options'];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function jsonBody(RequestInterface $request): array
    {
        $decoded = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function query(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);

        return $query;
    }

    /**
     * @return array<string, array{headers: array<string, string>, body: string}>
     */
    protected static function multipart(RequestInterface $request): array
    {
        self::assertMatchesRegularExpression('/^multipart\/form-data; boundary=(.+)$/', $request->getHeaderLine('Content-Type'));
        $boundary = substr($request->getHeaderLine('Content-Type'), strlen('multipart/form-data; boundary='));
        $body = (string) $request->getBody();
        self::assertStringEndsWith("--{$boundary}--\r\n", $body);

        $parts = [];
        foreach (array_slice(explode("--{$boundary}\r\n", substr($body, 0, -strlen("--{$boundary}--\r\n"))), 1) as $chunk) {
            [$head, $content] = explode("\r\n\r\n", $chunk, 2);
            $headers = [];
            foreach (explode("\r\n", $head) as $line) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
            self::assertSame(1, preg_match('/name="([^"]+)"/', $headers['content-disposition'], $match));
            $parts[$match[1]] = ['headers' => $headers, 'body' => substr($content, 0, -2)];
        }

        return $parts;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected static function messageData(array $overrides = []): array
    {
        return $overrides + [
            'tid' => 'msg_1',
            'title' => 'Deploy',
            'message' => 'v1.2 live',
            'application' => 'CI',
            'device' => 'All devices',
            'is_read' => false,
            'priority' => 1,
            'was_scheduled' => false,
            'created_at' => '24.09.2026 10:00:00',
        ];
    }
}
