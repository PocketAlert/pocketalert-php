<?php

declare(strict_types=1);

namespace PocketAlert\Exception;

use PocketAlert\Model\Question;

/**
 * {@see \PocketAlert\Client::ask()} ended without an answer.
 */
abstract class QuestionException extends PocketAlertException
{
    /**
     * @param Question $question the last known state of the question
     */
    public function __construct(
        string $message,
        public readonly Question $question,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
