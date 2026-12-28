<?php

declare(strict_types=1);

namespace PocketAlert\Resource;

use PocketAlert\Action;
use PocketAlert\ActionType;
use PocketAlert\Internal\Data;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\RequestBody;
use PocketAlert\Internal\Transport;
use PocketAlert\Internal\Upload;
use PocketAlert\Internal\Uuid;
use PocketAlert\Level;
use PocketAlert\Model\Message;
use PocketAlert\Model\MessagePage;
use PocketAlert\Model\MessageStat;
use PocketAlert\Model\MessageUsage;
use PocketAlert\Model\ScheduledMessageCreated;
use PocketAlert\Model\SentMessage;
use Psr\Http\Message\StreamInterface;

final class Messages
{
    /**
     * @internal use {@see \PocketAlert\Client::$messages}
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * Sends a push notification to every device, or to one device when $deviceId is set.
     * With $sendAt or $delay in the future the message is scheduled.
     *
     * @param string|null $deviceId device TID, or "all"
     * @param Level|string|int|null $level a Level, a level name or alias, or an integer -2..2
     * @param list<Action|array{type: ActionType|string, label: string, value: string}>|null $actions up to 3 buttons
     * @param \DateTimeInterface|string|int|null $sendAt a date (sent as RFC 3339), a string passed as is
     *        (RFC 3339, or "YYYY-MM-DD HH:MM" in the account timezone) or Unix seconds
     * @param \DateInterval|string|int|null $delay "30m", "2h", "1h30m" (units h, m, s; no days) or seconds
     * @param string|null $image an http(s) URL for the server to download, a data URL, or base64
     * @param string|resource|\SplFileInfo|StreamInterface|null $imageFile a local file to upload (max 10 MB);
     *        switches the request to multipart/form-data
     * @param string|null $idempotencyKey sent as Idempotency-Key; a UUID v4 is generated when omitted
     */
    public function send(
        string $title,
        string $message,
        ?string $applicationId = null,
        ?string $deviceId = null,
        Level|string|int|null $level = null,
        ?array $actions = null,
        \DateTimeInterface|string|int|null $sendAt = null,
        \DateInterval|string|int|null $delay = null,
        ?string $image = null,
        mixed $imageFile = null,
        ?string $imageFilename = null,
        ?string $idempotencyKey = null,
    ): SentMessage|ScheduledMessageCreated {
        if ($image !== null && $imageFile !== null) {
            throw new \InvalidArgumentException('Pass either image or imageFile, not both');
        }

        $fields = Params::compact([
            'title' => $title,
            'message' => $message,
            'application_id' => $applicationId,
            'device_id' => $deviceId,
            'level' => $level !== null ? Params::level($level) : null,
            'actions' => $actions !== null ? Params::actions($actions) : null,
            'send_at' => $sendAt !== null ? Params::sendAt($sendAt) : null,
            'delay' => $delay !== null ? Params::delay($delay) : null,
            'image' => $image,
        ]);

        $body = $imageFile !== null
            ? self::multipart($fields, Upload::part('image', $imageFile, $imageFilename))
            : RequestBody::json($fields);

        $data = Data::expectObject($this->transport->request(
            'POST',
            '/v1/messages',
            body: $body,
            headers: ['Idempotency-Key' => $idempotencyKey ?? Uuid::v4()],
        ));

        return ($data['scheduled'] ?? false) === true
            ? ScheduledMessageCreated::fromArray($data)
            : SentMessage::fromArray($data);
    }

    /**
     * Lists one page of messages.
     *
     * @param int|null $size page size (server default 1000)
     * @param 'asc'|'desc'|null $sort by creation, server default "desc"
     * @param string|null $deviceId only messages targeted at this device TID
     */
    public function list(
        ?int $offset = null,
        ?int $size = null,
        ?string $sort = null,
        ?string $deviceId = null,
    ): MessagePage {
        return MessagePage::fromArray(Data::expectObject($this->transport->request('GET', '/v2/messages', [
            'offset' => $offset,
            'size' => $size,
            'sort' => $sort,
            'tid' => $deviceId,
        ])));
    }

    /**
     * Iterates over every message, fetching pages lazily.
     *
     * @param int|null $size page size
     * @param 'asc'|'desc'|null $sort
     * @return \Generator<int, Message, mixed, void>
     */
    public function iterate(
        ?int $size = null,
        ?string $sort = null,
        ?string $deviceId = null,
        int $offset = 0,
    ): \Generator {
        while (true) {
            $page = $this->list(offset: $offset, size: $size, sort: $sort, deviceId: $deviceId);
            foreach ($page->data as $message) {
                yield $message;
            }

            if (!$page->hasMore || $page->data === [] || $page->nextOffset <= $offset) {
                return;
            }
            $offset = $page->nextOffset;
        }
    }

    /**
     * Fetches one message. The server marks it as read.
     */
    public function get(string $tid): Message
    {
        return Message::fromArray(Data::expectObject(
            $this->transport->request('GET', Params::path('/v1/messages/%s', $tid)),
        ));
    }

    /**
     * Deletes a message and its attachment.
     */
    public function delete(string $tid): void
    {
        // DELETE /v1/messages/bulk deletes every message on the account, and the server redirects
        // the same path with a slash at the end to it.
        if (in_array('bulk', array_map(trim(...), explode('/', $tid)), true)) {
            throw new \InvalidArgumentException('"bulk" is not a message TID');
        }

        $this->transport->send('DELETE', Params::path('/v1/messages/%s', $tid));
    }

    public function markRead(string $tid): void
    {
        $this->transport->send('PUT', Params::path('/v1/messages/%s', $tid), body: RequestBody::json(['is_read' => true]));
    }

    public function markAllRead(): void
    {
        $this->transport->send('PUT', '/v1/messages/read-all');
    }

    /**
     * Message counts per day in the account timezone.
     *
     * @return list<MessageStat>
     */
    public function stats(): array
    {
        return array_map(
            MessageStat::fromArray(...),
            Data::expectObjects($this->transport->request('GET', '/v1/messages/stat')),
        );
    }

    /**
     * Today's usage against the daily message limit.
     */
    public function usage(): MessageUsage
    {
        return MessageUsage::fromArray(Data::expectObject($this->transport->request('GET', '/v1/messages/usage')));
    }

    /**
     * @param array<string, mixed> $fields
     * @param array{name: string, contents: StreamInterface, filename: string, headers: array<string, string>} $file
     */
    private static function multipart(array $fields, array $file): RequestBody
    {
        $parts = [];
        foreach ($fields as $name => $value) {
            $parts[] = ['name' => $name, 'contents' => match (true) {
                is_array($value) => Params::json($value),
                is_string($value) => $value,
                is_int($value) => (string) $value,
                default => throw new \LogicException(sprintf('Unexpected value for "%s"', $name)),
            }];
        }
        $parts[] = $file;

        return RequestBody::multipart($parts);
    }
}
