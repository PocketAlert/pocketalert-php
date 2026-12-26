<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use PocketAlert\Action;
use PocketAlert\Level;
use PocketAlert\ScheduledStatus;
use PocketAlert\Tests\TestCase;

final class ResourcesTest extends TestCase
{
    public function testScheduledMessagesList(): void
    {
        $client = $this->client([self::json([[
            'tid' => 'sch_1',
            'title' => 'Later',
            'message' => 'Body',
            'priority' => 0,
            'status' => 'pending',
            'deliver_at' => '01.10.2026 11:00:00',
            'deliver_at_utc' => '2026-10-01T09:00:00Z',
            'tz' => 'Europe/Berlin',
            'application' => '',
            'device' => 'All devices',
            'created_at' => '24.09.2026 10:00:00',
        ]]), self::json([])]);

        $scheduled = $client->scheduledMessages->list(status: ScheduledStatus::Failed);
        $client->scheduledMessages->list(status: 'all');

        self::assertSame('/v1/messages/scheduled', $this->request(0)->getUri()->getPath());
        self::assertSame(['status' => 'failed'], self::query($this->request(0)));
        self::assertSame(['status' => 'all'], self::query($this->request(1)));
        self::assertSame('sch_1', $scheduled[0]->tid);
        self::assertSame('pending', $scheduled[0]->status);
        self::assertSame('01.10.2026 11:00:00', $scheduled[0]->deliverAt);
    }

    public function testScheduledMessagesListWithoutStatus(): void
    {
        $client = $this->client([self::json([])]);

        self::assertSame([], $client->scheduledMessages->list());
        self::assertSame('', $this->request()->getUri()->getQuery());
    }

    public function testScheduledMessagesCancel(): void
    {
        $client = $this->client([self::json(['message' => 'Scheduled message canceled'])]);
        $client->scheduledMessages->cancel('sch_1');

        self::assertSame('DELETE', $this->request()->getMethod());
        self::assertSame('/v1/messages/scheduled/sch_1', $this->request()->getUri()->getPath());
    }

    public function testApplicationsListAndGet(): void
    {
        $app = ['tid' => 'app_1', 'name' => 'CI', 'color' => '#FF5733', 'is_active' => true, 'created_at' => '24.09.2026 10:00:00'];
        $client = $this->client([self::json([$app]), self::json($app)]);

        $list = $client->applications->list();
        $one = $client->applications->get('app_1');

        self::assertSame('/v1/applications', $this->request(0)->getUri()->getPath());
        self::assertSame('/v1/applications/app_1', $this->request(1)->getUri()->getPath());
        self::assertSame('CI', $list[0]->name);
        self::assertSame('#FF5733', $one->color);
        self::assertTrue($one->isActive);
    }

    public function testApplicationsCreate(): void
    {
        $client = $this->client([self::json(['tid' => 'app_1', 'name' => 'CI', 'color' => '#000000', 'is_active' => false, 'created_at' => 'x'], 201)]);

        $app = $client->applications->create(
            name: 'CI',
            description: 'Build notifications',
            color: '#000000',
            icon: 'rocket',
            defaultLevel: Level::Low,
            isActive: false,
        );

        self::assertSame('POST', $this->request()->getMethod());
        self::assertSame([
            'name' => 'CI',
            'description' => 'Build notifications',
            'color' => '#000000',
            'icon' => 'rocket',
            'default_level' => -1,
            'is_active' => false,
        ], self::jsonBody($this->request()));
        self::assertSame('app_1', $app->tid);
    }

    public function testApplicationsUpdateSendsOnlyGivenFields(): void
    {
        $client = $this->client([self::success()]);
        $client->applications->update('app_1', color: '#FFFFFF', defaultLevel: 2);

        self::assertSame('PUT', $this->request()->getMethod());
        self::assertSame('/v1/applications/app_1', $this->request()->getUri()->getPath());
        self::assertSame(['color' => '#FFFFFF', 'default_level' => 2], self::jsonBody($this->request()));
    }

    public function testApplicationsDelete(): void
    {
        $client = $this->client([self::success()]);
        $client->applications->delete('app_1');

        self::assertSame('DELETE', $this->request()->getMethod());
        self::assertSame('/v1/applications/app_1', $this->request()->getUri()->getPath());
    }

    public function testApplicationsRejectOutOfRangeDefaultLevel(): void
    {
        $client = $this->client([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->applications->create(name: 'CI', defaultLevel: -3);
    }

    public function testDevices(): void
    {
        $device = ['tid' => 'dev_1', 'serial_number' => 'SN1', 'name' => 'Work iPhone', 'is_active' => true, 'created_at' => 'x'];
        $client = $this->client([self::json([$device]), self::json($device), self::success(), self::success()]);

        $list = $client->devices->list();
        $one = $client->devices->get('dev_1');
        $client->devices->update('dev_1', name: 'Personal iPhone');
        $client->devices->delete('dev_1');

        self::assertSame(['GET', '/v1/devices'], [$this->request(0)->getMethod(), $this->request(0)->getUri()->getPath()]);
        self::assertSame(['GET', '/v1/devices/tid/dev_1'], [$this->request(1)->getMethod(), $this->request(1)->getUri()->getPath()]);
        self::assertSame(['PUT', '/v1/devices/dev_1'], [$this->request(2)->getMethod(), $this->request(2)->getUri()->getPath()]);
        self::assertSame(['name' => 'Personal iPhone'], self::jsonBody($this->request(2)));
        self::assertSame(['DELETE', '/v1/devices/dev_1'], [$this->request(3)->getMethod(), $this->request(3)->getUri()->getPath()]);
        self::assertSame('SN1', $list[0]->serialNumber);
        self::assertSame('Work iPhone', $one->name);
    }

    public function testWebhooksCreateEncodesActions(): void
    {
        $client = $this->client([self::json([
            'tid' => 'wh_1',
            'name' => 'Grafana',
            'url' => 'abc',
            'application_tid' => 'app_1',
            'device_tid' => 'all',
            'message' => '%title%: %message%',
            'actions' => '[{"type":"view","label":"Open","value":"%url%"}]',
            'created_at' => 'x',
        ], 201)]);

        $webhook = $client->webhooks->create(
            name: 'Grafana',
            message: '%title%: %message%',
            applicationId: 'app_1',
            deviceId: 'all',
            defaultLevel: Level::High,
            actions: [Action::view('Open', '%url%')],
        );

        self::assertSame([
            'name' => 'Grafana',
            'message' => '%title%: %message%',
            'application_id' => 'app_1',
            'device_id' => 'all',
            'default_level' => 1,
            'actions' => '[{"type":"view","label":"Open","value":"%url%"}]',
        ], self::jsonBody($this->request()));
        self::assertSame('wh_1', $webhook->tid);
        self::assertNull($webhook->isActive);
        self::assertNull($webhook->defaultLevel);
    }

    public function testWebhooksUpdatePassesPreEncodedActions(): void
    {
        $client = $this->client([self::success()]);
        $client->webhooks->update(
            'wh_1',
            name: 'Grafana',
            message: '*',
            url: 'custom-slug',
            actions: '[{"type":"copy","label":"Copy","value":"%id%"}]',
            isActive: true,
        );

        self::assertSame(['PUT', '/v1/webhooks/wh_1'], [$this->request()->getMethod(), $this->request()->getUri()->getPath()]);
        self::assertSame([
            'name' => 'Grafana',
            'message' => '*',
            'url' => 'custom-slug',
            'actions' => '[{"type":"copy","label":"Copy","value":"%id%"}]',
            'is_active' => true,
        ], self::jsonBody($this->request()));
    }

    public function testWebhooksUpdateSendsOnlyGivenFields(): void
    {
        $client = $this->client([self::success()]);
        $client->webhooks->update('wh_1', isActive: false);

        self::assertSame(['is_active' => false], self::jsonBody($this->request()));
    }

    public function testWebhooksListGetDelete(): void
    {
        $webhook = ['tid' => 'wh_1', 'name' => 'G', 'url' => 'abc', 'application_tid' => '', 'device_tid' => '', 'message' => '*', 'actions' => '', 'default_level' => 2, 'is_active' => true, 'created_at' => 'x'];
        $client = $this->client([self::json([$webhook]), self::json($webhook), self::success()]);

        $list = $client->webhooks->list();
        $one = $client->webhooks->get('wh_1');
        $client->webhooks->delete('wh_1');

        self::assertSame('/v1/webhooks', $this->request(0)->getUri()->getPath());
        self::assertSame('/v1/webhooks/wh_1', $this->request(1)->getUri()->getPath());
        self::assertSame(['DELETE', '/v1/webhooks/wh_1'], [$this->request(2)->getMethod(), $this->request(2)->getUri()->getPath()]);
        self::assertCount(1, $list);
        self::assertSame(2, $one->defaultLevel);
        self::assertTrue($one->isActive);
    }

    public function testWebhooksHistory(): void
    {
        $client = $this->client([self::json([
            'requests' => [[
                'id' => 7,
                'method' => 'POST',
                'source_ip' => '203.0.113.9',
                'content_type' => 'application/json',
                'query' => '',
                'headers' => ['User-Agent' => 'Grafana'],
                'body' => '{"title":"x"}',
                'size' => 13,
                'status' => 'success',
                'error_code' => '',
                'rendered_message' => 'x',
                'message_tid' => 'msg_1',
                'priority' => null,
                'duration_ms' => 12,
                'created_at' => 'x',
            ]],
            'total' => 1,
            'page' => 2,
            'per' => 10,
            'retention_days' => 0,
            'webhook' => ['tid' => 'wh_1', 'name' => 'G', 'url' => 'abc', 'is_active' => true],
        ])]);

        $history = $client->webhooks->history('wh_1', page: 2, per: 10, status: 'success');

        self::assertSame('/v1/webhooks/wh_1/history', $this->request()->getUri()->getPath());
        self::assertSame(['page' => '2', 'per' => '10', 'status' => 'success'], self::query($this->request()));
        self::assertSame(7, $history->requests[0]->id);
        self::assertSame(['User-Agent' => 'Grafana'], $history->requests[0]->headers);
        self::assertNull($history->requests[0]->priority);
        self::assertSame(0, $history->retentionDays);
        self::assertSame('wh_1', $history->webhook->tid);
    }

    public function testApiKeys(): void
    {
        $client = $this->client([
            self::json([['tid' => 'key_1', 'name' => 'ci', 'token' => 'secret', 'is_active' => true, 'created_at' => 'x']]),
            self::json(['tid' => 'key_2', 'name' => 'ci-agent', 'token' => 'new-secret'], 201),
            self::success(),
        ]);

        $list = $client->apiKeys->list();
        $created = $client->apiKeys->create(name: 'ci-agent');
        $client->apiKeys->delete('key_1');

        self::assertSame('/v1/apikeys', $this->request(0)->getUri()->getPath());
        self::assertSame(['POST', '/v1/apikeys'], [$this->request(1)->getMethod(), $this->request(1)->getUri()->getPath()]);
        self::assertSame(['name' => 'ci-agent'], self::jsonBody($this->request(1)));
        self::assertFalse($this->request(1)->hasHeader('Idempotency-Key'));
        self::assertSame(['DELETE', '/v1/apikeys/key_1'], [$this->request(2)->getMethod(), $this->request(2)->getUri()->getPath()]);
        self::assertSame('secret', $list[0]->token);
        self::assertSame('new-secret', $created->token);
    }
}
