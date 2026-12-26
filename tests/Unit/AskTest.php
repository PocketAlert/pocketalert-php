<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use PocketAlert\Exception\AuthenticationException;
use PocketAlert\Exception\QuestionCancelledException;
use PocketAlert\Exception\QuestionTimeoutException;
use PocketAlert\Exception\ServerException;
use PocketAlert\Internal\Asker;
use PocketAlert\Model\Question;
use PocketAlert\Resource\Questions;
use PocketAlert\Tests\TestCase;

final class AskTest extends TestCase
{
    private float $now = 1000.0;

    /** @var list<float> */
    private array $pauses = [];

    private Questions $questions;

    public function testAnsweredOnFirstCreate(): void
    {
        $client = $this->client([self::json(self::answered(), 201)]);

        $question = $client->ask('Deploy v1.4.2?', options: ['Approve', 'Deny'], timeout: 600);

        self::assertNotNull($question->answer);
        self::assertSame('approve', $question->answer->option);
        self::assertCount(1, $this->history);
        self::assertSame('/v1/ask', $this->request()->getUri()->getPath());
        $body = self::jsonBody($this->request());
        self::assertSame(0, $body['wait']);
        self::assertSame(600, $body['timeout']);
        self::assertSame(30.0, $this->requestOptions()[RequestOptions::TIMEOUT]);
    }

    public function testPendingThenAnsweredAfterPolls(): void
    {
        $asker = $this->asker([
            self::json(self::pending(), 201),
            self::json(self::pending()),
            self::json(self::answered()),
        ]);

        $question = $asker->ask($this->create(...), 3600);

        self::assertSame('answered', $question->status);
        self::assertCount(3, $this->history);
        self::assertSame('GET', $this->request(1)->getMethod());
        self::assertSame('/v1/ask/q_1', $this->request(1)->getUri()->getPath());
        self::assertSame(['wait' => '25'], self::query($this->request(1)));
        self::assertSame([1.0, 1.0], $this->pauses, 'at least 1 s between polls when the server answers at once');
    }

    public function testExpiredWithDefaultAnswerIsReturned(): void
    {
        $asker = $this->asker([
            self::json(self::pending(), 201),
            self::json(QuestionsTest::questionData([
                'status' => 'expired',
                'default_answer' => 'deny',
                'answer' => ['option' => 'deny', 'label' => 'Deny', 'text' => null, 'default' => true],
            ])),
        ]);

        $question = $asker->ask($this->create(...), 3600);

        self::assertNotNull($question->answer);
        self::assertSame('deny', $question->answer->option);
        self::assertTrue($question->answer->default);
    }

    public function testExpiredWithoutDefaultThrowsTimeout(): void
    {
        $asker = $this->asker([self::json(self::pending(), 201), self::json(QuestionsTest::questionData(['status' => 'expired']))]);

        try {
            $asker->ask($this->create(...), 3600);
            self::fail('Expected a QuestionTimeoutException');
        } catch (QuestionTimeoutException $e) {
            self::assertSame('expired', $e->question->status);
        }
    }

    public function testCancelledThrowsCancelled(): void
    {
        $client = $this->client([self::json(QuestionsTest::questionData(['status' => 'cancelled']), 201)]);

        try {
            $client->ask('Deploy?');
            self::fail('Expected a QuestionCancelledException');
        } catch (QuestionCancelledException $e) {
            self::assertSame('q_1', $e->question->tid);
        }
    }

    public function testTransientErrorsKeepPolling(): void
    {
        $asker = $this->asker([
            self::json(self::pending(), 201),
            new Response(503),
            new ConnectException('cURL error 7: Failed to connect', new Request('GET', '/')),
            self::json(['error' => 'slow down'], 429, ['Retry-After' => '5']),
            self::json(self::answered()),
        ], maxRetries: 0);

        $question = $asker->ask($this->create(...), 3600);

        self::assertSame('answered', $question->status);
        self::assertCount(5, $this->history);
        self::assertSame([1.0, 1.0, 1.0, 5.0], $this->pauses);
    }

    public function testOtherApiErrorsPropagate(): void
    {
        $asker = $this->asker([self::json(self::pending(), 201), self::json(['error' => 'Unauthorized'], 401)]);

        $this->expectException(AuthenticationException::class);
        $asker->ask($this->create(...), 3600);
    }

    public function testCreateIsNotRetriedOn5xx(): void
    {
        $client = $this->client([new Response(502), self::json(self::answered(), 201)]);

        $this->expectException(ServerException::class);
        try {
            $client->ask('Deploy?');
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    public function testStopsAfterQuestionTimeoutPlusGrace(): void
    {
        $queue = [self::json(self::pending(), 201)];
        for ($i = 0; $i < 100; $i++) {
            $queue[] = self::json(self::pending());
        }
        $asker = $this->asker($queue, pollInterval: 10.0);

        try {
            $asker->ask($this->create(...), 60);
            self::fail('Expected a QuestionTimeoutException');
        } catch (QuestionTimeoutException $e) {
            self::assertSame('pending', $e->question->status);
        }

        self::assertSame(1090.0, $this->now, 'gives up at timeout + 30 s');
        self::assertSame('/v1/ask/q_1/cancel', $this->request()->getUri()->getPath(), 'takes the question back');
    }

    public function testDeadlineKeepsAnAnswerThatArrivedBeforeTheCancel(): void
    {
        $queue = [self::json(self::pending(), 201)];
        for ($i = 0; $i < 3; $i++) {
            $queue[] = self::json(self::pending());
        }
        $queue[] = self::json(self::answered());
        $asker = $this->asker($queue, pollInterval: 1.0);

        $question = $asker->ask($this->create(...), 3600, maxWait: 3.5);

        self::assertSame('answered', $question->status);
        self::assertSame('/v1/ask/q_1/cancel', $this->request()->getUri()->getPath());
    }

    public function testMaxWaitCancelsTheQuestion(): void
    {
        $queue = [self::json(self::pending(), 201)];
        for ($i = 0; $i < 3; $i++) {
            $queue[] = self::json(self::pending());
        }
        $queue[] = self::json(QuestionsTest::questionData(['status' => 'cancelled']));
        $asker = $this->asker($queue, pollInterval: 1.0);

        try {
            $asker->ask($this->create(...), 3600, maxWait: 3.5);
            self::fail('Expected a QuestionTimeoutException');
        } catch (QuestionTimeoutException $e) {
            self::assertSame('cancelled', $e->question->status);
        }

        self::assertSame('POST', $this->request()->getMethod());
        self::assertSame('/v1/ask/q_1/cancel', $this->request()->getUri()->getPath());
        self::assertSame(5.0, $this->requestOptions()[RequestOptions::TIMEOUT]);
        self::assertSame(0, self::jsonBody($this->request(0))['wait'], 'the create never holds the request open');
    }

    public function testMaxWaitCancelErrorsAreIgnored(): void
    {
        $asker = $this->asker([self::json(self::pending(), 201), new Response(500)]);

        try {
            $asker->ask($this->create(...), 3600, maxWait: 0.5);
            self::fail('Expected a QuestionTimeoutException');
        } catch (QuestionTimeoutException $e) {
            self::assertSame('pending', $e->question->status);
        }

        self::assertCount(2, $this->history);
        self::assertSame('/v1/ask/q_1/cancel', $this->request()->getUri()->getPath());
    }

    /**
     * @param list<mixed> $queue
     */
    private function asker(array $queue, float $pollInterval = 1.0, int $maxRetries = 2): Asker
    {
        $transport = $this->transport($queue, $maxRetries);
        $this->questions = new Questions($transport);

        return new Asker(
            $this->questions,
            $transport,
            sleeper: function (float $seconds): void {
                $this->pauses[] = $seconds;
                $this->now += $seconds;
            },
            clock: fn(): float => $this->now,
            minPollInterval: $pollInterval,
        );
    }

    private function create(int $wait): Question
    {
        return $this->questions->create(question: 'Deploy?', wait: $wait);
    }

    /**
     * @return array<string, mixed>
     */
    private static function pending(): array
    {
        return QuestionsTest::questionData();
    }

    /**
     * @return array<string, mixed>
     */
    private static function answered(): array
    {
        return QuestionsTest::questionData([
            'status' => 'answered',
            'answer' => ['option' => 'approve', 'label' => 'Approve', 'text' => null],
            'answered_at' => '2026-12-20T10:01:12Z',
        ]);
    }
}
