<?php

declare(strict_types=1);

namespace PocketAlert;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use PocketAlert\Exception\ConfigurationException;
use PocketAlert\Exception\QuestionCancelledException;
use PocketAlert\Exception\QuestionTimeoutException;
use PocketAlert\Internal\Asker;
use PocketAlert\Internal\Headers;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\Transport;
use PocketAlert\Model\Question;
use PocketAlert\Resource\ApiKeys;
use PocketAlert\Resource\Applications;
use PocketAlert\Resource\Devices;
use PocketAlert\Resource\Messages;
use PocketAlert\Resource\Questions;
use PocketAlert\Resource\ScheduledMessages;
use PocketAlert\Resource\Webhooks;

final class Client
{
    public const VERSION = '0.1.1';

    public const DEFAULT_BASE_URL = 'https://api.pocketalert.app';

    public readonly Messages $messages;

    public readonly ScheduledMessages $scheduledMessages;

    public readonly Applications $applications;

    public readonly Devices $devices;

    public readonly Webhooks $webhooks;

    public readonly ApiKeys $apiKeys;

    public readonly Questions $questions;

    private readonly Asker $asker;

    /**
     * When neither $apiKey nor $bearerToken is given, the API key is read from the
     * POCKETALERT_API_KEY environment variable.
     *
     * @param string|null $apiKey sent as the Token header
     * @param string|null $bearerToken JWT, sent as "Authorization: Bearer <jwt>"
     * @param string|null $baseUrl defaults to POCKETALERT_BASE_URL, else https://api.pocketalert.app
     * @param float $timeout seconds, per attempt
     * @param int $maxRetries extra attempts for retryable failures
     * @param array<string, string> $defaultHeaders added to every request
     *
     * @throws ConfigurationException
     */
    public function __construct(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        #[\SensitiveParameter]
        ?string $bearerToken = null,
        ?string $baseUrl = null,
        float $timeout = 30.0,
        int $maxRetries = 2,
        ?ClientInterface $httpClient = null,
        array $defaultHeaders = [],
    ) {
        $apiKey = $apiKey === '' ? null : $apiKey;
        $bearerToken = $bearerToken === '' ? null : $bearerToken;
        if ($apiKey === null && $bearerToken === null) {
            $apiKey = self::env('POCKETALERT_API_KEY');
        }
        if ($apiKey === null && $bearerToken === null) {
            throw new ConfigurationException(
                'No credentials: pass apiKey or bearerToken, or set the POCKETALERT_API_KEY environment variable',
            );
        }

        $baseUrl = rtrim($baseUrl ?? self::env('POCKETALERT_BASE_URL') ?? self::DEFAULT_BASE_URL, '/');
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
        if (!in_array($scheme, ['http', 'https'], true) || parse_url($baseUrl, PHP_URL_HOST) === null) {
            throw new ConfigurationException(sprintf('Invalid base URL "%s": expected an absolute http(s) URL', $baseUrl));
        }
        if ($timeout <= 0) {
            throw new ConfigurationException('timeout must be greater than 0');
        }
        if ($maxRetries < 0) {
            throw new ConfigurationException('maxRetries must not be negative');
        }

        $auth = [];
        if ($apiKey !== null) {
            $auth['Token'] = $apiKey;
        }
        if ($bearerToken !== null) {
            $auth['Authorization'] = 'Bearer ' . $bearerToken;
        }

        $headers = Headers::merge(
            ['Accept' => 'application/json', 'User-Agent' => 'pocketalert-php/' . self::VERSION],
            $auth,
            $defaultHeaders,
        );

        $transport = new Transport($httpClient ?? new GuzzleClient(), $baseUrl, $headers, $timeout, $maxRetries);

        $this->messages = new Messages($transport);
        $this->scheduledMessages = new ScheduledMessages($transport);
        $this->applications = new Applications($transport);
        $this->devices = new Devices($transport);
        $this->webhooks = new Webhooks($transport);
        $this->apiKeys = new ApiKeys($transport);
        $this->questions = new Questions($transport);
        $this->asker = new Asker($this->questions, $transport);
    }

    /**
     * Asks a question on the phone and blocks until it is answered. Long-polls in 25 s
     * slices, so it survives proxies that cut long requests; network errors, 5xx and 429
     * while polling are retried until the question's timeout (plus 30 s of grace).
     *
     * An expired question with a default answer is returned like an answered one
     * (`answer->default` is true).
     *
     * @param string|null $details extra text shown under the question
     * @param list<string|QuestionOption|array{label: string, id?: string, auth?: bool, destructive?: bool}>|null $options
     *        up to 3 buttons, including the text field; without options and text the buttons are
     *        Approve ("approve") and Deny ("deny")
     * @param bool|null $allowText add a text reply field
     * @param string|null $defaultAnswer option id reported as the answer if the question expires
     * @param \DateInterval|int|null $timeout seconds until the question expires, 30..86400 (default 3600)
     * @param string|null $deviceId device TID, or "all"
     * @param Level|string|int|null $level a Level, a level name or alias, or an integer -2..2
     * @param string|null $callbackUrl POSTed the question once it closes
     * @param float|null $maxWait give up after this many seconds: the question is cancelled
     *        (best effort) and QuestionTimeoutException is thrown
     *
     * @throws QuestionTimeoutException when it expires without an answer or default, or maxWait passes
     * @throws QuestionCancelledException when it is cancelled before an answer
     */
    public function ask(
        string $question,
        ?string $title = null,
        ?string $details = null,
        ?array $options = null,
        ?bool $allowText = null,
        ?string $textPlaceholder = null,
        ?string $defaultAnswer = null,
        \DateInterval|int|null $timeout = null,
        ?string $applicationId = null,
        ?string $deviceId = null,
        Level|string|int|null $level = null,
        ?string $callbackUrl = null,
        ?float $maxWait = null,
    ): Question {
        return $this->asker->ask(
            fn(int $wait): Question => $this->questions->create(
                question: $question,
                title: $title,
                details: $details,
                options: $options,
                allowText: $allowText,
                textPlaceholder: $textPlaceholder,
                defaultAnswer: $defaultAnswer,
                timeout: $timeout,
                wait: $wait,
                applicationId: $applicationId,
                deviceId: $deviceId,
                level: $level,
                callbackUrl: $callbackUrl,
            ),
            $timeout !== null ? Params::seconds($timeout) : Asker::DEFAULT_TIMEOUT,
            $maxWait,
        );
    }

    private static function env(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
