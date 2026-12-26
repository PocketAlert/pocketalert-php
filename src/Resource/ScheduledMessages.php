<?php

declare(strict_types=1);

namespace PocketAlert\Resource;

use PocketAlert\Internal\Data;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\Transport;
use PocketAlert\Model\ScheduledMessage;
use PocketAlert\ScheduledStatus;

final class ScheduledMessages
{
    /**
     * @internal use {@see \PocketAlert\Client::$scheduledMessages}
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * Lists scheduled messages, soonest first.
     *
     * @param ScheduledStatus|string|null $status a status, or "all"; the server defaults to pending
     * @return list<ScheduledMessage>
     */
    public function list(ScheduledStatus|string|null $status = null): array
    {
        $query = ['status' => $status instanceof ScheduledStatus ? $status->value : $status];

        return array_map(
            ScheduledMessage::fromArray(...),
            Data::expectObjects($this->transport->request('GET', '/v1/messages/scheduled', $query)),
        );
    }

    /**
     * Cancels a pending scheduled message.
     *
     * @throws \PocketAlert\Exception\ConflictException when it is already sent or canceled
     */
    public function cancel(string $tid): void
    {
        $this->transport->send('DELETE', Params::path('/v1/messages/scheduled/%s', $tid));
    }
}
