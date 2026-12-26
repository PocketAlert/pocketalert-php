<?php

declare(strict_types=1);

namespace PocketAlert\Exception;

/**
 * The question was cancelled (through the API or the console) before it was answered.
 */
final class QuestionCancelledException extends QuestionException {}
