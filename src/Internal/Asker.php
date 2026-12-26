<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

use PocketAlert\Exception\ConnectionException;
use PocketAlert\Exception\PocketAlertException;
use PocketAlert\Exception\QuestionCancelledException;
use PocketAlert\Exception\QuestionTimeoutException;
use PocketAlert\Exception\RateLimitException;
use PocketAlert\Exception\ServerException;
use PocketAlert\Model\Question;
use PocketAlert\QuestionStatus;
use PocketAlert\Resource\Questions;

/**
 * The polling loop behind {@see \PocketAlert\Client::ask()}.
 *
 * @internal
 */
final class Asker
{
    /** Proxies cut requests held open much longer than this. */
    public const WAIT_SLICE = 25;

    /** A server that answers a long-poll at once must not turn the loop into a busy loop. */
    public const MIN_POLL_INTERVAL = 1.0;

    public const DEFAULT_TIMEOUT = 3600;

    /** The server expires the question itself; the grace covers clock skew and its sweep interval. */
    private const EXPIRY_GRACE = 30.0;

    private const CANCEL_TIMEOUT = 5.0;

    /** Bounds a Retry-After pause so a daily-limit 429 does not stall the loop for hours. */
    private const MAX_RATE_LIMIT_PAUSE = 60.0;

    /** @var \Closure(float): void */
    private readonly \Closure $sleeper;

    /** @var \Closure(): float */
    private readonly \Closure $clock;

    /**
     * @param (\Closure(float): void)|null $sleeper receives seconds to sleep
     * @param (\Closure(): float)|null $clock monotonic seconds
     */
    public function __construct(
        private readonly Questions $questions,
        private readonly Transport $transport,
        private readonly int $waitSlice = self::WAIT_SLICE,
        private readonly float $minPollInterval = self::MIN_POLL_INTERVAL,
        ?\Closure $sleeper = null,
        ?\Closure $clock = null,
    ) {
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1_000_000));
            }
        };
        $this->clock = $clock ?? static fn(): float => hrtime(true) / 1e9;
    }

    /**
     * @param \Closure(int): Question $create creates the question, holding the request up to the given seconds
     * @param int $timeout the question's own timeout in seconds
     * @param float|null $maxWait local deadline in seconds; when it passes the question is cancelled
     *
     * @throws QuestionTimeoutException
     * @throws QuestionCancelledException
     */
    public function ask(\Closure $create, int $timeout, ?float $maxWait = null): Question
    {
        $start = ($this->clock)();
        $expiryDeadline = $start + $timeout + self::EXPIRY_GRACE;
        $localDeadline = $maxWait !== null ? $start + max(0.0, $maxWait) : null;
        $deadline = $localDeadline !== null ? min($localDeadline, $expiryDeadline) : $expiryDeadline;

        // Created without waiting: an interrupted long create would leave a
        // question on the phone whose id we never learn. Long waits happen
        // only in the polls below.
        $question = $create(0);
        $notBefore = $start + $this->minPollInterval;

        while ($question->isPending()) {
            $now = ($this->clock)();
            if ($notBefore > $now) {
                ($this->sleeper)(min($notBefore, $deadline) - $now);
                $now = ($this->clock)();
            }
            if ($now >= $deadline) {
                break;
            }

            $notBefore = $now + $this->minPollInterval;
            try {
                $question = $this->questions->get($question->tid, $this->slice($deadline - $now));
            } catch (RateLimitException $e) {
                if ($e->retryAfter !== null) {
                    $notBefore = max($notBefore, $now + min((float) $e->retryAfter, self::MAX_RATE_LIMIT_PAUSE));
                }
            } catch (ConnectionException | ServerException) {
                // Transient: the question is still open server-side, keep polling.
            }
        }

        if ($question->isPending()) {
            // Our deadline passed with the question open: take it back so the
            // phone stops offering it, and keep an answer that slipped in meanwhile.
            $question = $this->cancelQuietly($question);
            if (!$question->isPending() && $question->answer !== null) {
                return $question;
            }

            throw new QuestionTimeoutException(
                $localDeadline !== null && $localDeadline <= $expiryDeadline
                    ? sprintf('No answer to question %s within maxWait (%s s); the question was cancelled', $question->tid, $maxWait)
                    : sprintf('No answer to question %s before its timeout; the question was cancelled', $question->tid),
                $question,
            );
        }

        return self::result($question);
    }

    private static function result(Question $question): Question
    {
        return match ($question->statusEnum()) {
            QuestionStatus::Expired => $question->answer !== null
                ? $question
                : throw new QuestionTimeoutException(sprintf('Question %s expired without an answer', $question->tid), $question),
            QuestionStatus::Cancelled => throw new QuestionCancelledException(sprintf('Question %s was cancelled', $question->tid), $question),
            default => $question,
        };
    }

    private function slice(float $remaining): int
    {
        return max(0, min($this->waitSlice, (int) floor($remaining)));
    }

    private function cancelQuietly(Question $question): Question
    {
        try {
            return Question::fromArray(Data::expectObject($this->transport->request(
                'POST',
                Params::path('/v1/ask/%s/cancel', $question->tid),
                timeout: self::CANCEL_TIMEOUT,
                maxRetries: 0,
            )));
        } catch (PocketAlertException) {
            return $question;
        }
    }
}
