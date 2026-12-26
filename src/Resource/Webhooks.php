<?php

declare(strict_types=1);

namespace PocketAlert\Resource;

use PocketAlert\Action;
use PocketAlert\ActionType;
use PocketAlert\Internal\Data;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\RequestBody;
use PocketAlert\Internal\Transport;
use PocketAlert\Level;
use PocketAlert\Model\Webhook;
use PocketAlert\Model\WebhookHistory;

final class Webhooks
{
    /**
     * @internal use {@see \PocketAlert\Client::$webhooks}
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @return list<Webhook>
     */
    public function list(): array
    {
        return array_map(
            Webhook::fromArray(...),
            Data::expectObjects($this->transport->request('GET', '/v1/webhooks')),
        );
    }

    public function get(string $tid): Webhook
    {
        return Webhook::fromArray(Data::expectObject(
            $this->transport->request('GET', Params::path('/v1/webhooks/%s', $tid)),
        ));
    }

    /**
     * Creates an inbound receiver: services POST JSON to https://p4a.me/wh/{url}.
     *
     * @param string $message template: "*" forwards the whole payload, %field.path% extracts values
     * @param string|null $url custom slug; generated when omitted
     * @param string|null $deviceId device TID, or "all"
     * @param list<Action|array{type: ActionType|string, label: string, value: string}>|string|null $actions
     *        up to 3 buttons (label/value may contain %field.path%), or a pre-encoded JSON string
     */
    public function create(
        string $name,
        string $message,
        ?string $url = null,
        ?string $applicationId = null,
        ?string $deviceId = null,
        Level|int|null $defaultLevel = null,
        array|string|null $actions = null,
    ): Webhook {
        $body = Params::compact([
            'name' => $name,
            'message' => $message,
            'url' => $url,
            'application_id' => $applicationId,
            'device_id' => $deviceId,
            'default_level' => $defaultLevel !== null ? Params::priority($defaultLevel) : null,
            'actions' => $actions !== null ? self::actions($actions) : null,
        ]);

        return Webhook::fromArray(Data::expectObject(
            $this->transport->request('POST', '/v1/webhooks', body: RequestBody::json($body)),
        ));
    }

    /**
     * Updates a webhook. Only the arguments you pass are sent; the API applies them on top
     * of the stored webhook, so omitted fields keep their current values.
     *
     * @param string|null $deviceId device TID, or "all"
     * @param list<Action|array{type: ActionType|string, label: string, value: string}>|string|null $actions
     *        up to 3 buttons, or a pre-encoded JSON string ("[]" removes them)
     */
    public function update(
        string $tid,
        ?string $name = null,
        ?string $message = null,
        ?string $url = null,
        ?string $applicationId = null,
        ?string $deviceId = null,
        array|string|null $actions = null,
        ?bool $isActive = null,
    ): void {
        $body = Params::compact([
            'name' => $name,
            'message' => $message,
            'url' => $url,
            'application_id' => $applicationId,
            'device_id' => $deviceId,
            'actions' => $actions !== null ? self::actions($actions) : null,
            'is_active' => $isActive,
        ]);

        $this->transport->send('PUT', Params::path('/v1/webhooks/%s', $tid), body: RequestBody::json($body));
    }

    /**
     * Deletes a webhook and its history.
     */
    public function delete(string $tid): void
    {
        $this->transport->send('DELETE', Params::path('/v1/webhooks/%s', $tid));
    }

    /**
     * Recorded inbound requests, newest first.
     *
     * @param int|null $per page size, 1..200 (server default 50)
     * @param 'success'|'error'|null $status
     */
    public function history(string $tid, ?int $page = null, ?int $per = null, ?string $status = null): WebhookHistory
    {
        return WebhookHistory::fromArray(Data::expectObject($this->transport->request(
            'GET',
            Params::path('/v1/webhooks/%s/history', $tid),
            ['page' => $page, 'per' => $per, 'status' => $status],
        )));
    }

    /**
     * @param array<array-key, mixed>|string $actions
     */
    private static function actions(array|string $actions): string
    {
        return is_string($actions) ? $actions : Params::json(Params::actions($actions));
    }
}
