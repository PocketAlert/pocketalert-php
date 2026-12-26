<?php

declare(strict_types=1);

namespace PocketAlert\Exception;

/**
 * The question expired without an answer and without a default answer, or the
 * caller's maxWait passed (the question is then cancelled on a best-effort basis).
 */
final class QuestionTimeoutException extends QuestionException {}
