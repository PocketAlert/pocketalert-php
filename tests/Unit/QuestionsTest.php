<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use PocketAlert\Exception\ServerException;
use PocketAlert\Level;
use PocketAlert\Model\Question;
use PocketAlert\QuestionOption;
use PocketAlert\QuestionStatus;
use PocketAlert\Resource\Questions;
use PocketAlert\Tests\TestCase;

final class QuestionsTest extends TestCase
{
    public function testCreateMapsEveryParam(): void
    {
        $client = $this->client([self::json(self::questionData(['callback_secret' => 'sec']), 201)]);

        $question = $client->questions->create(
            question: 'Deploy v1.4.2?',
            title: 'Deploy',
            details: 'main@abc123',
            options: [
                'Later',
                new QuestionOption('Approve', id: 'approve', auth: true),
                ['label' => 'Deny', 'id' => 'deny', 'destructive' => true],
            ],
            allowText: true,
            textPlaceholder: 'Why?',
            defaultAnswer: 'deny',
            timeout: new \DateInterval('PT10M'),
            wait: 20,
            applicationId: 'app_1',
            deviceId: 'all',
            level: Level::High,
            callbackUrl: 'https://ci.example.com/hook',
        );

        self::assertSame('POST', $this->request()->getMethod());
        self::assertSame('/v1/ask', $this->request()->getUri()->getPath());
        self::assertSame([
            'question' => 'Deploy v1.4.2?',
            'title' => 'Deploy',
            'details' => 'main@abc123',
            'options' => [
                'Later',
                ['label' => 'Approve', 'id' => 'approve', 'auth' => true],
                ['label' => 'Deny', 'id' => 'deny', 'destructive' => true],
            ],
            'allow_text' => true,
            'text_placeholder' => 'Why?',
            'default_answer' => 'deny',
            'timeout' => 600,
            'wait' => 20,
            'application_id' => 'app_1',
            'device_id' => 'all',
            'level' => 'high',
            'callback_url' => 'https://ci.example.com/hook',
        ], self::jsonBody($this->request()));
        self::assertSame(35.0, $this->requestOptions()[RequestOptions::TIMEOUT]);
        self::assertSame('sec', $question->callbackSecret);
    }

    public function testCreateMinimalKeepsDefaultTimeout(): void
    {
        $client = $this->client([self::json(self::questionData(), 201)]);

        $client->questions->create(question: 'Ok?');

        self::assertSame(['question' => 'Ok?'], self::jsonBody($this->request()));
        self::assertSame(30.0, $this->requestOptions()[RequestOptions::TIMEOUT]);
    }

    public function testCreateRejectsBadOption(): void
    {
        $client = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->questions->create(question: 'Ok?', options: [['id' => 'x']]);
    }

    public function testCreateIsNotRetriedOn503(): void
    {
        $questions = new Questions($this->transport([new Response(503), self::json(self::questionData(), 201)]));

        $this->expectException(ServerException::class);
        try {
            $questions->create(question: 'Ok?', wait: 25);
        } finally {
            self::assertCount(1, $this->history);
        }
    }

    public function testGetWithWaitExtendsTimeout(): void
    {
        $client = $this->client([self::json(self::questionData()), self::json(self::questionData())], timeout: 60.0);

        $client->questions->get('q_1', wait: 25);
        self::assertSame('/v1/ask/q_1', $this->request()->getUri()->getPath());
        self::assertSame(['wait' => '25'], self::query($this->request()));
        self::assertSame(60.0, $this->requestOptions()[RequestOptions::TIMEOUT]);

        $client = $this->client([self::json(self::questionData())]);
        $client->questions->get('q_1', wait: 25);
        self::assertSame(40.0, $this->requestOptions()[RequestOptions::TIMEOUT]);
    }

    public function testGetMapsModel(): void
    {
        $client = $this->client([self::json(self::questionData([
            'status' => 'answered',
            'answer' => ['option' => 'approve', 'label' => 'Approve', 'text' => null, 'unknown' => 1],
            'answered_at' => '2026-12-20T10:01:12Z',
            'brand_new_field' => true,
        ]))]);

        $question = $client->questions->get('q_1');

        self::assertSame('', $this->request()->getUri()->getQuery());
        self::assertSame('q_1', $question->tid);
        self::assertSame(QuestionStatus::Answered, $question->statusEnum());
        self::assertSame('Deploy v1.4.2 to production?', $question->question);
        self::assertCount(2, $question->options);
        self::assertSame('approve', $question->options[0]->id);
        self::assertSame('Approve', $question->options[0]->label);
        self::assertFalse($question->allowText);
        self::assertNull($question->defaultAnswer);
        self::assertNotNull($question->answer);
        self::assertSame('approve', $question->answer->option);
        self::assertSame('Approve', $question->answer->label);
        self::assertNull($question->answer->text);
        self::assertFalse($question->answer->default);
        self::assertSame('2026-12-20T10:01:12Z', $question->answeredAt);
        self::assertSame('2026-12-20T11:00:00Z', $question->expiresAt);
        self::assertSame('m_3jd9', $question->messageTid);
        self::assertTrue($question->raw['brand_new_field']);
    }

    public function testListAndCancel(): void
    {
        $client = $this->client([
            self::json([self::questionData()]),
            self::json([]),
            self::json(self::questionData(['status' => 'cancelled'])),
        ]);

        $list = $client->questions->list(QuestionStatus::Pending);
        $client->questions->list();
        $cancelled = $client->questions->cancel('q_1');

        self::assertSame('/v1/ask', $this->request(0)->getUri()->getPath());
        self::assertSame(['status' => 'pending'], self::query($this->request(0)));
        self::assertSame('', $this->request(1)->getUri()->getQuery());
        self::assertContainsOnlyInstancesOf(Question::class, $list);
        self::assertSame('POST', $this->request(2)->getMethod());
        self::assertSame('/v1/ask/q_1/cancel', $this->request(2)->getUri()->getPath());
        self::assertSame('cancelled', $cancelled->status);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function questionData(array $overrides = []): array
    {
        return $overrides + [
            'tid' => 'q_1',
            'status' => 'pending',
            'question' => 'Deploy v1.4.2 to production?',
            'options' => [['id' => 'approve', 'label' => 'Approve'], ['id' => 'deny', 'label' => 'Deny']],
            'allow_text' => false,
            'answer' => null,
            'answered_at' => null,
            'expires_at' => '2026-12-20T11:00:00Z',
            'created_at' => '2026-12-20T10:00:00Z',
            'message_tid' => 'm_3jd9',
        ];
    }
}
