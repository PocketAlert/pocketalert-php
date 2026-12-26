<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use PocketAlert\Action;
use PocketAlert\ActionType;
use PocketAlert\Level;
use PocketAlert\Model\Application;
use PocketAlert\Model\Message;
use PocketAlert\Model\MessagePage;
use PocketAlert\Model\MessageUsage;
use PocketAlert\Model\Webhook;
use PocketAlert\Model\WebhookHistory;
use PocketAlert\QuestionStatus;
use PocketAlert\Tests\TestCase;

final class ModelsTest extends TestCase
{
    public function testUnknownResponseFieldsAreIgnoredButKeptInRaw(): void
    {
        $client = $this->client([self::json(self::messageData([
            'sound' => 'chime',
            'labels' => ['a', 'b'],
            'actions' => [['type' => 'view', 'label' => 'Open', 'value' => 'https://x.test', 'style' => 'primary']],
        ]))]);

        $message = $client->messages->get('msg_1');

        self::assertSame('msg_1', $message->tid);
        self::assertSame('chime', $message->raw['sound']);
        self::assertSame(['a', 'b'], $message->raw['labels']);
        self::assertSame(['type' => 'view', 'label' => 'Open', 'value' => 'https://x.test'], $message->actions[0]->toArray());
    }

    public function testMessageQuestion(): void
    {
        $message = Message::fromArray(['tid' => 'm', 'question' => [
            'tid' => 'q1',
            'status' => 'answered',
            'answer' => ['option' => 'approve', 'label' => 'Approve', 'text' => null],
            'answered_at' => '2026-12-26T10:00:00Z',
            'expires_at' => '2026-12-26T11:00:00Z',
        ]]);

        self::assertSame('q1', $message->question?->tid);
        self::assertSame(QuestionStatus::Answered, $message->question->statusEnum());
        self::assertSame('approve', $message->question->answer?->option);
        self::assertNull(Message::fromArray(['tid' => 'm'])->question);
    }

    public function testApplicationDefaultLevel(): void
    {
        self::assertSame(-1, Application::fromArray(['tid' => 'a', 'default_level' => -1])->defaultLevel);
        self::assertNull(Application::fromArray(['tid' => 'a', 'default_level' => null])->defaultLevel);
    }

    public function testMissingOptionalFieldsBecomeNullOrZero(): void
    {
        $message = Message::fromArray(['tid' => 'm']);

        self::assertSame('m', $message->tid);
        self::assertSame('', $message->title);
        self::assertSame(0, $message->priority);
        self::assertFalse($message->isRead);
        self::assertSame([], $message->actions);
        self::assertNull($message->attachment);
    }

    public function testMistypedFieldsAreCoerced(): void
    {
        $message = Message::fromArray(['tid' => 42, 'priority' => '2', 'is_read' => 1, 'actions' => 'nope', 'attachment' => 'nope']);

        self::assertSame('42', $message->tid);
        self::assertSame(2, $message->priority);
        self::assertTrue($message->isRead);
        self::assertSame([], $message->actions);
        self::assertNull($message->attachment);
    }

    public function testMessagePageWithoutMeta(): void
    {
        $page = MessagePage::fromArray(['data' => [self::messageData()]]);

        self::assertCount(1, $page->data);
        self::assertSame(0, $page->total);
        self::assertFalse($page->hasMore);
    }

    public function testUnlimitedUsageHasNullLimit(): void
    {
        $usage = MessageUsage::fromArray(['used' => 3, 'limit' => null, 'unlimited' => true, 'rejected' => 0, 'resets_at' => 'x']);

        self::assertNull($usage->limit);
        self::assertTrue($usage->unlimited);
    }

    public function testWebhookNullableFields(): void
    {
        $webhook = Webhook::fromArray(['tid' => 'w', 'default_level' => null]);

        self::assertNull($webhook->defaultLevel);
        self::assertNull($webhook->isActive);
        self::assertSame('', $webhook->actions);
    }

    public function testWebhookHistoryWithoutWebhookObject(): void
    {
        $history = WebhookHistory::fromArray(['requests' => [['id' => 1, 'headers' => null]]]);

        self::assertSame([], $history->requests[0]->headers);
        self::assertSame('', $history->webhook->tid);
    }

    public function testActionKeepsUnknownTypesAsStrings(): void
    {
        $known = Action::fromArray(['type' => 'copy', 'label' => 'Copy', 'value' => 'x']);
        $unknown = Action::fromArray(['type' => 'share', 'label' => 'Share', 'value' => 'x']);

        self::assertSame(ActionType::Copy, $known->type);
        self::assertSame('share', $unknown->type);
        self::assertSame('share', $unknown->typeValue());
        self::assertSame('{"type":"share","label":"Share","value":"x"}', json_encode($unknown));
    }

    public function testActionFactories(): void
    {
        self::assertSame(['type' => 'view', 'label' => 'Open', 'value' => 'https://x.test'], Action::view('Open', 'https://x.test')->toArray());
        self::assertSame(['type' => 'copy', 'label' => 'Copy', 'value' => 'abc'], Action::copy('Copy', 'abc')->toArray());

        $http = Action::http('Restart', 'https://ops.test/restart', 'POST', ['Authorization' => 'Bearer t'], '{"force":true}');
        self::assertSame(ActionType::Http, $http->type);
        self::assertSame(
            ['url' => 'https://ops.test/restart', 'method' => 'POST', 'headers' => ['Authorization' => 'Bearer t'], 'body' => '{"force":true}'],
            json_decode($http->value, true),
        );
        self::assertSame('{"url":"https://ops.test/x"}', Action::http('Ping', 'https://ops.test/x')->value);
    }

    public function testLevelPriorityMapping(): void
    {
        foreach ([-2 => Level::Silent, -1 => Level::Low, 0 => Level::Default, 1 => Level::High, 2 => Level::Critical] as $priority => $level) {
            self::assertSame($level, Level::fromPriority($priority));
            self::assertSame($priority, $level->priority());
        }

        self::assertNull(Level::tryFromPriority(3));
        $this->expectException(\ValueError::class);
        Level::fromPriority(-3);
    }
}
