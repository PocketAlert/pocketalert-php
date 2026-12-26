<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Contract;

use PHPUnit\Framework\Attributes\Group;
use PocketAlert\Action;
use PocketAlert\Client;
use PocketAlert\Level;
use PocketAlert\Model\ApiKey;
use PocketAlert\Model\Application;
use PocketAlert\Model\Device;
use PocketAlert\Model\Message;
use PocketAlert\Model\MessageStat;
use PocketAlert\Model\Question;
use PocketAlert\Model\ScheduledMessage;
use PocketAlert\Model\ScheduledMessageCreated;
use PocketAlert\Model\SentMessage;
use PocketAlert\Model\Webhook;
use PocketAlert\QuestionOption;
use PocketAlert\QuestionStatus;
use PocketAlert\ScheduledStatus;
use PocketAlert\Tests\TestCase;

/**
 * Calls every SDK method against a Prism mock of spec/openapi.json. Prism runs with
 * --errors, so a request that violates the spec (path, method, params, body) fails.
 * Run via scripts/contract-test.sh.
 */
#[Group('contract')]
final class ContractTest extends TestCase
{
    private const TID = 'qm47b9pzxzxgqm47b9pzxzxgq';

    private Client $client;

    protected function setUp(): void
    {
        $url = getenv('PRISM_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('PRISM_URL is not set; run scripts/contract-test.sh');
        }

        $this->client = new Client(apiKey: 'contract-test-key', baseUrl: $url, timeout: 10.0, maxRetries: 0);
    }

    public function testSendJson(): void
    {
        $sent = $this->client->messages->send(
            title: 'Deploy finished',
            message: 'v1.4.2 is live',
            applicationId: self::TID,
            deviceId: 'all',
            level: Level::High,
            actions: [
                Action::view('Open dashboard', 'https://status.example.com'),
                Action::http('Ack', 'https://ops.example.com/ack', 'POST'),
                ['type' => 'copy', 'label' => 'Copy SHA', 'value' => 'abc123'],
            ],
            image: 'https://example.com/chart.png',
        );

        self::assertContainsOnlyInstancesOf(SentMessage::class, [$sent]);
    }

    public function testSendScheduled(): void
    {
        $byDate = $this->client->messages->send(title: 'Later', message: 'Body', level: -1, sendAt: new \DateTimeImmutable('+1 hour'));
        $byDelay = $this->client->messages->send(title: 'Later', message: 'Body', level: 'critical', delay: 1800);

        self::assertThat($byDate, self::logicalOr(self::isInstanceOf(SentMessage::class), self::isInstanceOf(ScheduledMessageCreated::class)));
        self::assertThat($byDelay, self::logicalOr(self::isInstanceOf(SentMessage::class), self::isInstanceOf(ScheduledMessageCreated::class)));
    }

    public function testSendMultipart(): void
    {
        $sent = $this->client->messages->send(
            title: 'Chart',
            message: 'See attached',
            deviceId: self::TID,
            level: 2,
            actions: [Action::copy('Copy', 'x')],
            delay: '30m',
            imageFile: self::FIXTURES . '/pixel.png',
        );

        self::assertNotSame('', $sent->tid);
    }

    public function testMessagesReadEndpoints(): void
    {
        $page = $this->client->messages->list(offset: 0, size: 10, sort: 'desc', deviceId: self::TID);
        self::assertContainsOnlyInstancesOf(Message::class, $page->data);

        $count = 0;
        foreach ($this->client->messages->iterate(size: 5, sort: 'asc') as $message) {
            self::assertInstanceOf(Message::class, $message);
            if (++$count >= 20) {
                break;
            }
        }

        self::assertNotSame('', $this->client->messages->get(self::TID)->tid);
        self::assertContainsOnlyInstancesOf(MessageStat::class, $this->client->messages->stats());
        self::assertIsInt($this->client->messages->usage()->used);
    }

    public function testMessagesWriteEndpoints(): void
    {
        $this->client->messages->markRead(self::TID);
        $this->client->messages->markAllRead();
        $this->client->messages->delete(self::TID);

        $this->expectNotToPerformAssertions();
    }

    public function testScheduledMessages(): void
    {
        self::assertContainsOnlyInstancesOf(ScheduledMessage::class, $this->client->scheduledMessages->list());
        self::assertContainsOnlyInstancesOf(ScheduledMessage::class, $this->client->scheduledMessages->list(ScheduledStatus::Failed));
        self::assertContainsOnlyInstancesOf(ScheduledMessage::class, $this->client->scheduledMessages->list('all'));

        $this->client->scheduledMessages->cancel(self::TID);
    }

    public function testApplications(): void
    {
        self::assertContainsOnlyInstancesOf(Application::class, $this->client->applications->list());
        self::assertNotSame('', $this->client->applications->get(self::TID)->tid);

        $created = $this->client->applications->create(
            name: 'Production API',
            description: 'Alerts from prod',
            color: '#FF5733',
            icon: 'server',
            defaultLevel: Level::High,
            isActive: true,
        );
        self::assertNotSame('', $created->tid);

        $this->client->applications->update(self::TID, name: 'Renamed', defaultLevel: 0, isActive: false);
        $this->client->applications->delete(self::TID);
    }

    public function testDevices(): void
    {
        self::assertContainsOnlyInstancesOf(Device::class, $this->client->devices->list());
        self::assertNotSame('', $this->client->devices->get(self::TID)->tid);

        $this->client->devices->update(self::TID, name: 'Work iPhone');
        $this->client->devices->delete(self::TID);
    }

    public function testWebhooks(): void
    {
        self::assertContainsOnlyInstancesOf(Webhook::class, $this->client->webhooks->list());
        self::assertNotSame('', $this->client->webhooks->get(self::TID)->tid);

        $created = $this->client->webhooks->create(
            name: 'Grafana',
            message: '%title%: %message%',
            url: 'grafana-prod',
            applicationId: self::TID,
            deviceId: 'all',
            defaultLevel: Level::Critical,
            actions: [Action::view('Open', '%url%')],
        );
        self::assertNotSame('', $created->tid);

        $this->client->webhooks->update(
            self::TID,
            name: 'Grafana',
            message: '*',
            url: 'grafana-prod',
            applicationId: self::TID,
            deviceId: self::TID,
            actions: '[]',
            isActive: true,
        );

        $history = $this->client->webhooks->history(self::TID, page: 1, per: 50, status: 'error');
        self::assertIsInt($history->total);

        $this->client->webhooks->delete(self::TID);
    }

    public function testApiKeys(): void
    {
        self::assertContainsOnlyInstancesOf(ApiKey::class, $this->client->apiKeys->list());
        self::assertNotSame('', $this->client->apiKeys->create(name: 'ci-agent')->token);

        $this->client->apiKeys->delete(self::TID);
    }

    public function testQuestions(): void
    {
        $created = $this->client->questions->create(
            question: 'Deploy v1.4.2 to production?',
            title: 'Deploy',
            details: 'main@abc123',
            options: ['Later', new QuestionOption('Approve', id: 'approve', auth: true), ['label' => 'Deny', 'id' => 'deny', 'destructive' => true]],
            allowText: false,
            textPlaceholder: 'Why?',
            defaultAnswer: 'deny',
            timeout: 600,
            wait: 0,
            applicationId: self::TID,
            deviceId: 'all',
            level: Level::High,
            callbackUrl: 'https://ci.example.com/hook',
        );
        self::assertNotSame('', $created->tid);

        self::assertNotSame('', $this->client->questions->get(self::TID)->tid);
        self::assertNotSame('', $this->client->questions->get(self::TID, wait: 1)->tid);
        self::assertContainsOnlyInstancesOf(Question::class, $this->client->questions->list());
        self::assertContainsOnlyInstancesOf(Question::class, $this->client->questions->list(QuestionStatus::Answered));
        self::assertNotSame('', $this->client->questions->cancel(self::TID)->tid);
    }

    public function testAsk(): void
    {
        $question = $this->client->ask('Deploy v1.4.2 to production?', options: ['Approve', 'Deny'], timeout: 60, maxWait: 5.0);

        self::assertNotSame('pending', $question->status);
    }
}
