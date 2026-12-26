<?php

declare(strict_types=1);

namespace PocketAlert\Resource;

use PocketAlert\Internal\Data;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\RequestBody;
use PocketAlert\Internal\Transport;
use PocketAlert\Level;
use PocketAlert\Model\Question;
use PocketAlert\QuestionOption;
use PocketAlert\QuestionStatus;

/**
 * Questions answered from the phone (approvals). For a blocking call that waits for
 * the answer use {@see \PocketAlert\Client::ask()}.
 */
final class Questions
{
    /** Long-polls get this much on top of `wait` so the server answers before the client gives up. */
    private const WAIT_TIMEOUT_MARGIN = 15.0;

    /**
     * @internal use {@see \PocketAlert\Client::$questions}
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * Sends a push whose buttons answer the question. Counts against the daily message quota.
     * Never retried on network errors or 5xx: a retry could send a second push.
     *
     * @param string|null $details extra text shown under the question
     * @param list<string|QuestionOption|array{label: string, id?: string, auth?: bool, destructive?: bool}>|null $options
     *        up to 3 buttons, including the text field; without options and text the buttons are
     *        Approve ("approve") and Deny ("deny")
     * @param bool|null $allowText add a text reply field
     * @param string|null $defaultAnswer option id reported as the answer if the question expires
     * @param \DateInterval|int|null $timeout seconds until the question expires, 30..86400 (server default 3600)
     * @param int|null $wait hold the request open up to this many seconds (0..900) for the answer
     * @param string|null $deviceId device TID, or "all"
     * @param Level|string|int|null $level a Level, a level name or alias, or an integer -2..2
     * @param string|null $callbackUrl POSTed the question once it closes, signed with the returned callbackSecret
     */
    public function create(
        string $question,
        ?string $title = null,
        ?string $details = null,
        ?array $options = null,
        ?bool $allowText = null,
        ?string $textPlaceholder = null,
        ?string $defaultAnswer = null,
        \DateInterval|int|null $timeout = null,
        ?int $wait = null,
        ?string $applicationId = null,
        ?string $deviceId = null,
        Level|string|int|null $level = null,
        ?string $callbackUrl = null,
    ): Question {
        $body = Params::compact([
            'question' => $question,
            'title' => $title,
            'details' => $details,
            'options' => $options !== null ? Params::questionOptions($options) : null,
            'allow_text' => $allowText,
            'text_placeholder' => $textPlaceholder,
            'default_answer' => $defaultAnswer,
            'timeout' => $timeout !== null ? Params::seconds($timeout) : null,
            'wait' => $wait,
            'application_id' => $applicationId,
            'device_id' => $deviceId,
            'level' => $level !== null ? Params::level($level) : null,
            'callback_url' => $callbackUrl,
        ]);

        return Question::fromArray(Data::expectObject($this->transport->request(
            'POST',
            '/v1/ask',
            body: RequestBody::json($body),
            timeout: $this->timeoutFor($wait),
        )));
    }

    /**
     * @param int|null $wait hold the request open up to this many seconds (0..900) while the question is pending
     */
    public function get(string $tid, ?int $wait = null): Question
    {
        return Question::fromArray(Data::expectObject($this->transport->request(
            'GET',
            Params::path('/v1/ask/%s', $tid),
            ['wait' => $wait],
            timeout: $this->timeoutFor($wait),
        )));
    }

    /**
     * Lists the newest 50 questions.
     *
     * @return list<Question>
     */
    public function list(QuestionStatus|string|null $status = null): array
    {
        $query = ['status' => $status instanceof QuestionStatus ? $status->value : $status];

        return array_map(
            Question::fromArray(...),
            Data::expectObjects($this->transport->request('GET', '/v1/ask', $query)),
        );
    }

    /**
     * Cancels a pending question and removes the push from the phone. A question that is
     * already closed is returned unchanged.
     */
    public function cancel(string $tid): Question
    {
        return Question::fromArray(Data::expectObject(
            $this->transport->request('POST', Params::path('/v1/ask/%s/cancel', $tid)),
        ));
    }

    private function timeoutFor(?int $wait): ?float
    {
        if ($wait === null || $wait <= 0) {
            return null;
        }

        return max($this->transport->timeout, $wait + self::WAIT_TIMEOUT_MARGIN);
    }
}
