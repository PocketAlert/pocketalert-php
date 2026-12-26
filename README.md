<div align="center">

# Pocket Alert PHP SDK

**Push notifications to your phone from PHP and Laravel.**

Send push notifications from your code, ask for an approval and wait for the answer, and manage your Pocket Alert account.

[![Packagist](https://img.shields.io/packagist/v/pocketalert/pocketalert-php?color=f97316)](https://packagist.org/packages/pocketalert/pocketalert-php)
[![CI](https://github.com/PocketAlert/pocketalert-php/actions/workflows/ci.yml/badge.svg)](https://github.com/PocketAlert/pocketalert-php/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

[Website](https://pocketalert.app) · [Documentation](https://info.pocketalert.app/) · [Packagist](https://packagist.org/packages/pocketalert/pocketalert-php) · [Releases](https://github.com/PocketAlert/pocketalert-php/releases)

<img src="https://raw.githubusercontent.com/PocketAlert/pocketalert-php/main/assets/hero.png" alt="Code that asks for a deploy approval, and the push notification with Approve and Deny buttons" width="900">

</div>

## Features

- **Send in one call.** Pick the application, the device and the level, or reach every device by default.
- **Ask and wait.** `$client->ask()` blocks until someone taps Approve or Deny on the phone and returns the answer.
- **Alert levels.** Levels run from `silent` to `critical`, and critical alerts get through Do Not Disturb.
- **Action buttons.** Open a URL, call a webhook or copy text right from the notification.
- **Scheduled delivery.** Send at a set time or after a delay, and cancel any time.
- **Images.** Attach a picture by URL or upload a file.
- **Manage everything.** Messages, applications, devices, webhooks with request history, and API keys. `iterate()` pages through the whole history for you.
- **Safe retries.** Failed requests are retried with backoff, but never in a way that could deliver a push twice.
- **Typed, one dependency.** PHP 8.1+, Guzzle 7 or 8, readonly response models and enums. [Laravel](#laravel) setup takes a minute.

## Quick start

```bash
composer require pocketalert/pocketalert-php
export POCKETALERT_API_KEY="..."   # from https://pocketalert.app/account/apikeys
```

```php
use PocketAlert\Client;

$client = new Client(); // reads POCKETALERT_API_KEY
$client->messages->send(title: 'Hello', message: 'It works 🎉');
```

To receive it, install the Pocket Alert app ([iOS](https://apps.apple.com/us/app/pocket-alert/id6446805143), [Android](https://play.google.com/store/apps/details?id=com.pocketalert.app)) and sign in.

## Configuration

```php
$client = new Client(
    apiKey: 'YOUR_API_KEY',                     // header "Token"; default: env POCKETALERT_API_KEY
    bearerToken: null,                          // JWT, sent as "Authorization: Bearer <jwt>" instead
    baseUrl: null,                              // default: env POCKETALERT_BASE_URL, else https://api.pocketalert.app
    timeout: 30.0,                              // seconds, per attempt
    maxRetries: 2,                              // extra attempts, see "Retries and idempotency"
    httpClient: null,                           // any GuzzleHttp\ClientInterface (proxy, middleware, ...)
    defaultHeaders: ['X-Source' => 'billing'],  // added to every request
);
```

With neither `apiKey` nor `bearerToken`, the key is read from `POCKETALERT_API_KEY`; if that is
empty too, the constructor throws `PocketAlert\Exception\ConfigurationException`.

## Send notifications

```php
use PocketAlert\Level;

$sent = $client->messages->send(
    title: 'Disk almost full',
    message: 'db-1: 92% used',
    applicationId: 'APP_TID',   // optional
    deviceId: 'DEVICE_TID',     // optional; omit to reach every device
    level: Level::High,
);
echo $sent->tid, ' ', $sent->priority; // priority is the level the server applied, -2..2
```

> The critical level and images need a paid plan. On the free plan critical is delivered as high, and a message with an image is refused with an error.

### Levels

| `Level` case | Integer | Behavior |
|---|---|---|
| `Level::Silent` | `-2` | Delivered to the tray only, no sound or vibration |
| `Level::Low` | `-1` | Quiet, does not interrupt |
| `Level::Default` | `0` | Standard banner and sound |
| `Level::High` | `1` | Time-sensitive, gets through Focus and the scheduled summary |
| `Level::Critical` | `2` | Wakes the device through the silent switch and Do Not Disturb |

`level` accepts a `PocketAlert\Level` case, its name (`'high'`) or its integer. Responses carry the resolved level
as an integer `priority`; convert it with `Level::fromPriority($message->priority)`.

### Action buttons

Up to three buttons per notification:

```php
use PocketAlert\Action;
use PocketAlert\ActionType;

$client->messages->send(
    title: 'Deploy failed',
    message: 'main @ 4f2c1e9',
    actions: [
        Action::view('Open logs', 'https://ci.example.com/runs/42'),
        Action::http('Retry', 'https://ci.example.com/api/runs/42/retry', method: 'POST', headers: ['Authorization' => 'Bearer …']),
        Action::copy('Copy SHA', '4f2c1e9'),
        // or: new Action(ActionType::View, 'Open', 'https://…'), or ['type' => 'view', 'label' => 'Open', 'value' => 'https://…']
    ],
);
```

`view` opens a URL, `http` fires a background request, `copy` copies text.

### Scheduling

Pass `sendAt` or `delay` (at most 30 days ahead) and `send()` returns a
`PocketAlert\Model\ScheduledMessageCreated` instead of a `SentMessage`:

```php
use PocketAlert\Model\ScheduledMessageCreated;

$result = $client->messages->send(title: 'Standup', message: 'in 10 minutes', sendAt: new DateTimeImmutable('tomorrow 09:50'));
$result = $client->messages->send(title: 'Reminder', message: 'Check the oven', delay: '1h30m');

if ($result instanceof ScheduledMessageCreated) {
    echo $result->deliverAtUtc; // RFC 3339
}
```

- `sendAt`: a `DateTimeInterface` (sent as RFC 3339 with its offset), a string passed as is
  (RFC 3339, or `YYYY-MM-DD HH:MM` read in the account timezone) or Unix seconds.
- `delay`: `'30m'`, `'2h'`, `'1h30m'` (units `h`, `m`, `s`; there is no day unit), seconds as an
  integer, or a `DateInterval` (converted to seconds).

```php
use PocketAlert\ScheduledStatus;

$pending = $client->scheduledMessages->list();                        // pending (default)
$failed = $client->scheduledMessages->list(ScheduledStatus::Failed);  // or 'all'
$client->scheduledMessages->cancel('SCHEDULED_TID');                  // ConflictException if already sent/canceled
```

### Images

An image (paid plans) can be given as text, sent in the JSON body:

```php
$client->messages->send(title: 'Chart', message: 'CPU last hour', image: 'https://example.com/cpu.png'); // or a data URL / base64
```

or uploaded from a local file, which switches the request to `multipart/form-data` (max 10 MB):

```php
$client->messages->send(title: 'Chart', message: 'CPU last hour', imageFile: '/tmp/cpu.png');
$client->messages->send(title: 'Photo', message: 'Front door', imageFile: fopen($path, 'rb'), imageFilename: 'door.jpg');
// imageFile also accepts SplFileInfo and PSR-7 streams
```

## Ask and wait for an answer

`ask()` sends a push with answer buttons and blocks until someone answers on the phone.
Without `options` the buttons are Approve (`approve`) and Deny (`deny`).

```php
use PocketAlert\Exception\QuestionCancelledException;
use PocketAlert\Exception\QuestionTimeoutException;

try {
    $question = $client->ask(
        'Deploy v1.4.2 to production?',
        details: 'main@abc123, 14 commits',
        timeout: 900, // seconds until the question expires (default 3600)
    );
} catch (QuestionTimeoutException | QuestionCancelledException $e) {
    exit(1); // no answer: $e->question holds the last state
}

if ($question->answer?->option !== 'approve') {
    exit(1);
}
deploy();
```

- Custom buttons: `options: ['Restart', new QuestionOption('Roll back', id: 'rollback', destructive: true)]`
  (up to 3; `auth: true` requires unlocking the phone). `allowText: true` adds a text reply,
  read from `$question->answer->text`.
- `defaultAnswer: 'deny'` is returned when the question expires (`$question->answer->default` is `true`);
  without it an expired question throws `QuestionTimeoutException`.
- `maxWait: 120.0` gives up earlier: the question is cancelled (the push disappears) and
  `QuestionTimeoutException` is thrown.
- `ask()` long-polls in 25 s slices and keeps polling through network errors, 5xx and 429. Creating
  the question is never retried on network errors or 5xx, since that would send a second push.

The lower-level calls are on `$client->questions`: `create(...)` (with `wait` up to 900 s),
`get($tid, wait: 25)`, `list(QuestionStatus::Pending)` (newest 50) and `cancel($tid)`.

## Manage your account

### Messages

```php
// One page (GET /v2/messages)
$page = $client->messages->list(offset: 0, size: 50, sort: 'desc', deviceId: 'DEVICE_TID');
foreach ($page->data as $message) {
    echo $message->title, PHP_EOL;
}
if ($page->hasMore) {
    $next = $client->messages->list(offset: $page->nextOffset, size: 50);
}

// Every message, pages fetched lazily
foreach ($client->messages->iterate(size: 200) as $message) {
    // ...
}

$message = $client->messages->get('MESSAGE_TID'); // also marks it as read
$client->messages->markRead('MESSAGE_TID');
$client->messages->markAllRead();
$client->messages->delete('MESSAGE_TID');

foreach ($client->messages->stats() as $day) {     // per-day counts, account timezone
    echo "{$day->date}: {$day->count}", PHP_EOL;
}

$usage = $client->messages->usage();               // today's usage against the daily limit
echo $usage->unlimited ? 'unlimited' : "{$usage->used}/{$usage->limit}";
```

A message created by a question carries its outcome in `question` (status and answer).

`DELETE /v1/messages/bulk` (delete every message on the account) is intentionally not exposed.

### Applications

```php
use PocketAlert\Level;

$app = $client->applications->create(name: 'Production API', color: '#FF5733', defaultLevel: Level::High);
$apps = $client->applications->list();
$app = $client->applications->get($app->tid);
$client->applications->update($app->tid, name: 'Prod API', description: 'Alerts from prod');
$client->applications->delete($app->tid);
```

`update()` changes only the arguments you pass. The API currently skips `isActive: false` and
empty strings on update, so an application cannot be deactivated or have a field cleared this way.

### Devices

```php
$devices = $client->devices->list();
$device = $client->devices->get('DEVICE_TID');
$client->devices->update('DEVICE_TID', name: 'Work iPhone');
$client->devices->delete('DEVICE_TID');
```

A phone that receives push notifications can only be removed in the Pocket Alert app or console; with an API key the API refuses with 403 (`PermissionDeniedException`). Devices without push can be deleted with a key.

### Webhooks

Webhooks turn JSON posted by other services to `https://p4a.me/wh/{url}` into notifications.

```php
use PocketAlert\Action;

$webhook = $client->webhooks->create(
    name: 'Grafana',
    message: '%title%: %message%',             // "*" forwards the whole payload
    actions: [Action::view('Open', '%ruleUrl%')], // or a JSON string
);
echo "https://p4a.me/wh/{$webhook->url}";

$client->webhooks->update($webhook->tid, isActive: false); // omitted fields keep their current values
$history = $client->webhooks->history($webhook->tid, page: 1, per: 50, status: 'error');
foreach ($history->requests as $request) {
    echo "{$request->createdAt} {$request->status} {$request->errorCode}", PHP_EOL;
}
$client->webhooks->delete($webhook->tid);
```

### API keys

```php
$key = $client->apiKeys->create(name: 'ci-agent');
echo $key->token; // plaintext key
$keys = $client->apiKeys->list();
$client->apiKeys->delete($key->tid);
```

## Laravel

Register the client as a singleton in a service provider:

```php
// app/Providers/AppServiceProvider.php
use PocketAlert\Client;

public function register(): void
{
    $this->app->singleton(Client::class, fn () => new Client(
        apiKey: config('services.pocketalert.key'),
    ));
}
```

```php
// config/services.php
'pocketalert' => ['key' => env('POCKETALERT_API_KEY')],
```

Then type-hint `PocketAlert\Client` in controllers, jobs or listeners. The older
[`pocketalert/laravel-client`](https://packagist.org/packages/pocketalert/laravel-client) package
only covers sending messages; new code should use this SDK.

## Error handling

Every exception extends `PocketAlert\Exception\PocketAlertException`.

| Condition | Exception |
|---|---|
| any non-2xx response | `ApiException` (`statusCode`, `getMessage()`, `body`, `headers`, `details`) |
| 400 | `BadRequestException` |
| 401 | `AuthenticationException` |
| 403 (plan feature or limit) | `PermissionDeniedException` |
| 404, or 500 with `record not found` | `NotFoundException` |
| 409 | `ConflictException` |
| 422 | `UnprocessableEntityException` |
| 429 daily limit | `RateLimitException` (`limit`, `used`, `resetsAt`, `retryAfter`, `upgradeUrl`) |
| other 5xx | `ServerException` |
| network failure | `ConnectionException` |
| timeout | `TimeoutException` (extends `ConnectionException`) |
| missing credentials, bad options | `ConfigurationException` |
| `ask()`: expired without answer, or `maxWait` passed | `QuestionTimeoutException` (`question`) |
| `ask()`: question cancelled | `QuestionCancelledException` (`question`) |

Invalid arguments (an integer level outside -2..2, an unreadable `imageFile`, an empty TID) throw
PHP's `\InvalidArgumentException` before any request is made.

```php
use PocketAlert\Exception\ApiException;
use PocketAlert\Exception\ConnectionException;
use PocketAlert\Exception\NotFoundException;
use PocketAlert\Exception\RateLimitException;

try {
    $client->messages->send(title: 'Hello', message: 'World');
} catch (RateLimitException $e) {
    echo "Daily limit {$e->limit} reached, resets at {$e->resetsAt}";
} catch (NotFoundException $e) {
    echo 'Unknown application or device';
} catch (ApiException $e) {
    echo "API error {$e->statusCode}: {$e->getMessage()}";
} catch (ConnectionException $e) {
    echo 'Network problem: ' . $e->getMessage();
}
```

## Retries and idempotency

Failed requests are retried up to `maxRetries` times (default 2):

- network errors, timeouts, 408, 500, 502, 503, 504: retried for `GET`, `PUT` and `DELETE` only.
  `POST` (sending a message, creating resources) is never retried on these, because the request may
  already have been processed and a retry could deliver a duplicate push;
- 500 `record not found` is a not-found error and is never retried;
- 429: retried for every method, but only when `Retry-After` is at most 60 seconds. The daily
  limit answers with hours, so it surfaces immediately as `RateLimitException`.

The delay is `Retry-After` when present, otherwise exponential backoff (0.5 s, 1 s, 2 s, ... capped
at 8 s, ±25 % jitter). Set `maxRetries: 0` to disable retries.

Every `send()` carries an `Idempotency-Key` header: a UUID v4 generated per call and reused across
its retries, or your own via `idempotencyKey: 'order-42-shipped'`. The server will deduplicate on it
once support ships; sending it already keeps current SDK versions safe.

## Timestamps and forward compatibility

`createdAt` and `deliverAt` are display strings in the account timezone, formatted
`DD.MM.YYYY HH:MM:SS` (not ISO 8601); they are kept as strings. `deliverAtUtc` and `resetsAt`
are RFC 3339 and can be parsed with `new DateTimeImmutable($value)`.

Response models ignore fields they do not know and default missing ones to `null`/zero; the
decoded JSON is always available as `$model->raw`.

## Other SDKs and tools

[Node.js](https://github.com/PocketAlert/pocketalert-node) · [Python](https://github.com/PocketAlert/pocketalert-python) · [Go](https://github.com/PocketAlert/pocketalert-go) · [CLI](https://github.com/PocketAlert/cli)

<details>
<summary><b>Development</b></summary>

```bash
composer install
composer test            # unit tests, no network
composer analyse         # PHPStan, level max
composer cs              # code style check (composer cs:fix to fix)
bash scripts/contract-test.sh  # contract tests against a Prism mock of spec/openapi.json (needs Node 20)
```

`spec/openapi.json` is a copy of the [published OpenAPI spec](https://pocketalert.app/openapi.json). The `spec-sync` workflow refreshes it daily and opens a pull request with the contract test result.

**Release.** Update `Client::VERSION` and [CHANGELOG.md](CHANGELOG.md), merge to `main`, then push a matching tag:

```bash
git tag v0.1.1 && git push origin v0.1.1
```

The release workflow checks that the tag matches the version, runs the tests, and creates the GitHub release. Packagist picks up the tag on its own.

</details>

## License

[MIT](LICENSE)
