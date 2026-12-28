<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PocketAlert\Action;
use PocketAlert\ActionType;
use PocketAlert\Level;
use PocketAlert\Model\Message;
use PocketAlert\Model\ScheduledMessageCreated;
use PocketAlert\Model\SentMessage;
use PocketAlert\Tests\TestCase;

final class MessagesTest extends TestCase
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    public function testSendMapsEveryParameterToTheJsonBody(): void
    {
        $client = $this->client([self::json(['tid' => 't1', 'title' => 'Deploy', 'message' => 'v1.2 live', 'priority' => 1, 'created_at' => '24.09.2026 10:00:00'], 201)]);

        $client->messages->send(
            title: 'Deploy',
            message: 'v1.2 live',
            applicationId: 'app_1',
            deviceId: 'dev_1',
            level: Level::High,
            actions: [
                new Action(ActionType::View, 'Open', 'https://example.com/deploys/1'),
                ['type' => 'copy', 'label' => 'Copy SHA', 'value' => 'abc123'],
                ['type' => ActionType::Http, 'label' => 'Ack', 'value' => '{"url":"https://example.com/ack"}'],
            ],
            sendAt: new \DateTimeImmutable('2026-10-01 09:00:00', new \DateTimeZone('+02:00')),
            image: 'https://example.com/chart.png',
        );

        $request = $this->request();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.pocketalert.app/v1/messages', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame([
            'title' => 'Deploy',
            'message' => 'v1.2 live',
            'application_id' => 'app_1',
            'device_id' => 'dev_1',
            'level' => 'high',
            'actions' => [
                ['type' => 'view', 'label' => 'Open', 'value' => 'https://example.com/deploys/1'],
                ['type' => 'copy', 'label' => 'Copy SHA', 'value' => 'abc123'],
                ['type' => 'http', 'label' => 'Ack', 'value' => '{"url":"https://example.com/ack"}'],
            ],
            'send_at' => '2026-10-01T09:00:00+02:00',
            'image' => 'https://example.com/chart.png',
        ], self::jsonBody($request));
    }

    public function testSendOmitsUnsetOptionalParameters(): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(title: 'Hi', message: 'There');

        self::assertSame(['title' => 'Hi', 'message' => 'There'], self::jsonBody($this->request()));
    }

    /**
     * @return iterable<string, array{Level|string|int, string|int}>
     */
    public static function levels(): iterable
    {
        yield 'enum' => [Level::Critical, 'critical'];
        yield 'name' => ['low', 'low'];
        yield 'alias' => ['urgent', 'urgent'];
        yield 'int' => [-2, -2];
        yield 'zero' => [0, 0];
    }

    #[DataProvider('levels')]
    public function testSendLevelForms(Level|string|int $level, string|int $expected): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(title: 'T', message: 'M', level: $level);

        self::assertSame($expected, self::jsonBody($this->request())['level']);
    }

    public function testSendRejectsOutOfRangeIntegerLevel(): void
    {
        $client = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->messages->send(title: 'T', message: 'M', level: 3);
    }

    /**
     * @return iterable<string, array{\DateTimeInterface|string|int, string|int}>
     */
    public static function sendAtValues(): iterable
    {
        yield 'utc date' => [new \DateTimeImmutable('2026-10-01 09:00:00', new \DateTimeZone('UTC')), '2026-10-01T09:00:00+00:00'];
        yield 'mutable date' => [new \DateTime('2026-10-01 09:00:00', new \DateTimeZone('Europe/Berlin')), '2026-10-01T09:00:00+02:00'];
        yield 'string' => ['2026-10-01 09:00', '2026-10-01 09:00'];
        yield 'unix' => [1790000000, 1790000000];
    }

    #[DataProvider('sendAtValues')]
    public function testSendAtConversion(\DateTimeInterface|string|int $sendAt, string|int $expected): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(title: 'T', message: 'M', sendAt: $sendAt);

        self::assertSame($expected, self::jsonBody($this->request())['send_at']);
    }

    /**
     * @return iterable<string, array{\DateInterval|string|int, string}>
     */
    public static function delays(): iterable
    {
        yield 'duration string' => ['30m', '30m'];
        yield 'seconds' => [1800, '1800'];
        yield 'interval' => [new \DateInterval('PT2H'), '7200'];
    }

    #[DataProvider('delays')]
    public function testDelayIsSentAsString(\DateInterval|string|int $delay, string $expected): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(title: 'T', message: 'M', delay: $delay);

        self::assertSame($expected, self::jsonBody($this->request())['delay']);
    }

    public function testSendGeneratesUuidIdempotencyKey(): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201), self::json(['tid' => 't2'], 201)]);
        $client->messages->send(title: 'T', message: 'M');
        $client->messages->send(title: 'T', message: 'M');

        $first = $this->request(0)->getHeaderLine('Idempotency-Key');
        $second = $this->request(1)->getHeaderLine('Idempotency-Key');
        self::assertMatchesRegularExpression(self::UUID_V4, $first);
        self::assertMatchesRegularExpression(self::UUID_V4, $second);
        self::assertNotSame($first, $second);
    }

    public function testSendUsesGivenIdempotencyKey(): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(title: 'T', message: 'M', idempotencyKey: 'order-42');

        self::assertSame('order-42', $this->request()->getHeaderLine('Idempotency-Key'));
    }

    public function testSendReturnsSentMessage(): void
    {
        $client = $this->client([self::json([
            'tid' => 'zvtf',
            'title' => 'Deploy',
            'message' => 'v1.2 live',
            'priority' => 1,
            'application' => 'CI',
            'actions' => [['type' => 'view', 'label' => 'Open', 'value' => 'https://example.com']],
            'attachment' => ['tid' => 'att', 'file_name' => 'chart.png', 'content_type' => 'image/png', 'file_size' => 42],
            'created_at' => '24.09.2026 10:00:00',
        ], 201)]);

        $sent = $client->messages->send(title: 'Deploy', message: 'v1.2 live');

        self::assertInstanceOf(SentMessage::class, $sent);
        self::assertSame('zvtf', $sent->tid);
        self::assertSame(1, $sent->priority);
        self::assertSame('CI', $sent->application);
        self::assertNull($sent->device);
        self::assertSame(ActionType::View, $sent->actions[0]->type);
        self::assertSame('chart.png', $sent->attachment?->fileName);
        self::assertSame(42, $sent->attachment->fileSize);
        self::assertNull($sent->attachment->link);
        self::assertSame('24.09.2026 10:00:00', $sent->createdAt);
    }

    public function testSendReturnsScheduledMessageCreated(): void
    {
        $client = $this->client([self::json([
            'tid' => 'sch_1',
            'scheduled' => true,
            'status' => 'pending',
            'title' => 'Later',
            'message' => 'Body',
            'priority' => 0,
            'deliver_at' => '01.10.2026 11:00:00',
            'deliver_at_utc' => '2026-10-01T09:00:00Z',
            'tz' => 'Europe/Berlin',
        ], 201)]);

        $created = $client->messages->send(title: 'Later', message: 'Body', delay: '1h');

        self::assertInstanceOf(ScheduledMessageCreated::class, $created);
        self::assertTrue($created->scheduled);
        self::assertSame('pending', $created->status);
        self::assertSame('2026-10-01T09:00:00Z', $created->deliverAtUtc);
        self::assertSame('Europe/Berlin', $created->tz);
        self::assertSame([], $created->actions);
    }

    public function testSendWithImageFilePathUsesMultipart(): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);

        $client->messages->send(
            title: 'Chart',
            message: 'See attached',
            deviceId: 'dev_1',
            level: 2,
            actions: [Action::view('Open', 'https://example.com')],
            sendAt: 1790000000,
            imageFile: self::FIXTURES . '/pixel.png',
        );

        $request = $this->request();
        self::assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));
        self::assertMatchesRegularExpression(self::UUID_V4, $request->getHeaderLine('Idempotency-Key'));

        $parts = self::multipart($request);
        self::assertSame(['title', 'message', 'device_id', 'level', 'actions', 'send_at', 'image'], array_keys($parts));
        self::assertSame('Chart', $parts['title']['body']);
        self::assertSame('2', $parts['level']['body']);
        self::assertSame('1790000000', $parts['send_at']['body']);
        self::assertSame('[{"type":"view","label":"Open","value":"https://example.com"}]', $parts['actions']['body']);
        self::assertSame('form-data; name="image"; filename="pixel.png"', $parts['image']['headers']['content-disposition']);
        self::assertSame('image/png', $parts['image']['headers']['content-type']);
        self::assertSame(file_get_contents(self::FIXTURES . '/pixel.png'), $parts['image']['body']);
    }

    public function testSendWithStreamResourceSniffsTypeAndNamesFile(): void
    {
        $resource = fopen('php://memory', 'r+b');
        self::assertIsResource($resource);
        fwrite($resource, (string) file_get_contents(self::FIXTURES . '/pixel.png'));
        rewind($resource);

        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(title: 'T', message: 'M', imageFile: $resource);

        $parts = self::multipart($this->request());
        self::assertSame('form-data; name="image"; filename="image.png"', $parts['image']['headers']['content-disposition']);
        self::assertSame('image/png', $parts['image']['headers']['content-type']);
    }

    public function testSendWithSplFileInfoAndExplicitFilename(): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(
            title: 'T',
            message: 'M',
            imageFile: new \SplFileInfo(self::FIXTURES . '/pixel.png'),
            imageFilename: 'report.jpg',
        );

        $parts = self::multipart($this->request());
        self::assertSame('form-data; name="image"; filename="report.jpg"', $parts['image']['headers']['content-disposition']);
        self::assertSame('image/jpeg', $parts['image']['headers']['content-type']);
    }

    public function testSendWithPsrStream(): void
    {
        $client = $this->client([self::json(['tid' => 't1'], 201)]);
        $client->messages->send(title: 'T', message: 'M', imageFile: Utils::streamFor('not an image'));

        $parts = self::multipart($this->request());
        self::assertSame('form-data; name="image"; filename="image"', $parts['image']['headers']['content-disposition']);
        self::assertSame('application/octet-stream', $parts['image']['headers']['content-type']);
        self::assertSame('not an image', $parts['image']['body']);
    }

    public function testSendRejectsMissingImageFile(): void
    {
        $client = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->messages->send(title: 'T', message: 'M', imageFile: '/nonexistent/image.png');
    }

    public function testSendRejectsImageAndImageFileTogether(): void
    {
        $client = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->messages->send(title: 'T', message: 'M', image: 'https://example.com/a.png', imageFile: self::FIXTURES . '/pixel.png');
    }

    public function testSendRejectsMalformedAction(): void
    {
        $client = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->messages->send(title: 'T', message: 'M', actions: [['type' => 'view', 'label' => 'Open']]);
    }

    public function testListSendsQueryParameters(): void
    {
        $client = $this->client([self::json(['data' => [self::messageData()], 'meta' => ['total' => 5, 'has_more' => true, 'next_offset' => 3]])]);

        $page = $client->messages->list(offset: 2, size: 1, sort: 'asc', deviceId: 'dev_1');

        $request = $this->request();
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/v2/messages', $request->getUri()->getPath());
        self::assertSame(['offset' => '2', 'size' => '1', 'sort' => 'asc', 'tid' => 'dev_1'], self::query($request));
        self::assertCount(1, $page->data);
        self::assertSame(5, $page->total);
        self::assertTrue($page->hasMore);
        self::assertSame(3, $page->nextOffset);
    }

    public function testListWithoutParametersSendsNoQuery(): void
    {
        $client = $this->client([self::json(['data' => [], 'meta' => ['total' => 0, 'has_more' => false, 'next_offset' => 0]])]);
        $client->messages->list();

        self::assertSame('', $this->request()->getUri()->getQuery());
    }

    public function testIterateFollowsNextOffsetAcrossPages(): void
    {
        $client = $this->client([
            self::json(['data' => [self::messageData(['tid' => 'a']), self::messageData(['tid' => 'b'])], 'meta' => ['total' => 3, 'has_more' => true, 'next_offset' => 2]]),
            self::json(['data' => [self::messageData(['tid' => 'c'])], 'meta' => ['total' => 3, 'has_more' => false, 'next_offset' => 3]]),
        ]);

        $tids = [];
        foreach ($client->messages->iterate(size: 2, deviceId: 'dev_1') as $message) {
            self::assertInstanceOf(Message::class, $message);
            $tids[] = $message->tid;
        }

        self::assertSame(['a', 'b', 'c'], $tids);
        self::assertCount(2, $this->history);
        self::assertSame(['offset' => '0', 'size' => '2', 'tid' => 'dev_1'], self::query($this->request(0)));
        self::assertSame(['offset' => '2', 'size' => '2', 'tid' => 'dev_1'], self::query($this->request(1)));
    }

    public function testIterateStopsWhenOffsetDoesNotAdvance(): void
    {
        $client = $this->client([
            self::json(['data' => [self::messageData()], 'meta' => ['total' => 9, 'has_more' => true, 'next_offset' => 0]]),
        ]);

        self::assertCount(1, iterator_to_array($client->messages->iterate()));
    }

    public function testIterateIsLazy(): void
    {
        $client = $this->client([
            self::json(['data' => [self::messageData(['tid' => 'a'])], 'meta' => ['total' => 2, 'has_more' => true, 'next_offset' => 1]]),
        ]);

        foreach ($client->messages->iterate() as $message) {
            self::assertSame('a', $message->tid);

            break;
        }

        self::assertCount(1, $this->history);
    }

    public function testGet(): void
    {
        $client = $this->client([self::json(self::messageData(['attachment' => ['tid' => 'att', 'file_name' => 'a.png', 'content_type' => 'image/png', 'file_size' => 3, 'link' => 'https://cdn.example/a.png']]))]);

        $message = $client->messages->get('msg/1');

        self::assertSame('GET', $this->request()->getMethod());
        self::assertSame('/v1/messages/msg%2F1', $this->request()->getUri()->getPath());
        self::assertSame('msg_1', $message->tid);
        self::assertSame('All devices', $message->device);
        self::assertFalse($message->isRead);
        self::assertSame('https://cdn.example/a.png', $message->attachment?->link);
    }

    public function testDelete(): void
    {
        $client = $this->client([self::success()]);
        $client->messages->delete('msg_1');

        self::assertSame('DELETE', $this->request()->getMethod());
        self::assertSame('/v1/messages/msg_1', $this->request()->getUri()->getPath());
    }

    public function testMarkRead(): void
    {
        $client = $this->client([self::success()]);
        $client->messages->markRead('msg_1');

        self::assertSame('PUT', $this->request()->getMethod());
        self::assertSame('/v1/messages/msg_1', $this->request()->getUri()->getPath());
        self::assertSame(['is_read' => true], self::jsonBody($this->request()));
    }

    public function testMarkAllRead(): void
    {
        $client = $this->client([self::success()]);
        $client->messages->markAllRead();

        self::assertSame('PUT', $this->request()->getMethod());
        self::assertSame('/v1/messages/read-all', $this->request()->getUri()->getPath());
        self::assertSame('', (string) $this->request()->getBody());
    }

    public function testStats(): void
    {
        $client = $this->client([self::json([['date' => '2026-09-20', 'count' => 42], ['date' => '2026-09-21', 'count' => 7]])]);

        $stats = $client->messages->stats();

        self::assertSame('/v1/messages/stat', $this->request()->getUri()->getPath());
        self::assertCount(2, $stats);
        self::assertSame('2026-09-20', $stats[0]->date);
        self::assertSame(42, $stats[0]->count);
    }

    public function testUsage(): void
    {
        $client = $this->client([self::json(['used' => 12, 'limit' => 50, 'unlimited' => false, 'rejected' => 1, 'resets_at' => '2026-09-25T00:00:00Z'])]);

        $usage = $client->messages->usage();

        self::assertSame(12, $usage->used);
        self::assertSame(50, $usage->limit);
        self::assertFalse($usage->unlimited);
        self::assertSame(1, $usage->rejected);
        self::assertSame('2026-09-25T00:00:00Z', $usage->resetsAt);
    }

    public function testEmptyTidIsRejected(): void
    {
        $client = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->messages->delete('');
    }

    #[DataProvider('collectionTids')]
    public function testDeleteRefusesTidsThatAddressTheCollection(string $tid): void
    {
        $client = $this->client([self::success()]);

        try {
            $client->messages->delete($tid);
            self::fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->history);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function collectionTids(): array
    {
        return ['every message' => ['bulk'], 'redirected to bulk' => ['bulk/'], 'dot' => ['.'], 'dots' => ['..']];
    }
}
