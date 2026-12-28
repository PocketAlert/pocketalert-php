# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [0.1.2] - 2026-12-28

### Security

- `$client->messages->delete('bulk')` is refused before any request. It reached `DELETE /v1/messages/bulk`, which
  deletes every message on the account. Ids that are `.` or `..` are refused as well.
- Redirects are no longer followed. No API call needs one, and a redirect to another host would have
  received the API key in the `Token` header.

## [0.1.1] - 2026-12-26

### Fixed

- Guzzle 8 is supported next to Guzzle 7, so the package installs into a new Laravel 13 app.

## [0.1.0] - 2026-12-26

Initial release.

### Added

- `PocketAlert\Client` with API key (`Token` header) or JWT (`Authorization: Bearer`) auth,
  `POCKETALERT_API_KEY` / `POCKETALERT_BASE_URL` environment fallback, per-attempt timeout,
  injectable Guzzle client and default headers.
- Resources: `messages` (send, list, iterate, get, delete, markRead, markAllRead, stats, usage),
  `scheduledMessages` (list, cancel), `applications`, `devices`, `webhooks` (incl. history), `apiKeys`.
- `send()` with levels, action buttons, scheduling (`sendAt`, `delay`), image URLs and
  multipart file uploads; automatic `Idempotency-Key`.
- Typed, forward-compatible response models with the raw payload kept in `->raw`.
- Exception hierarchy mapped from HTTP status, including `500 record not found` → `NotFoundException`
  and rate-limit details on `RateLimitException`.
- Automatic retries for idempotent requests on network errors, 408 and 5xx, and for any request
  on 429 with a short `Retry-After`.
- Approvals: `$client->questions` (`create`, `get` with long-poll `wait`, `list`, `cancel`)
  over `/v1/ask`, and the blocking `$client->ask(...)` helper that polls in 25 s slices until the
  question is answered, returns default answers of expired questions, and throws
  `QuestionTimeoutException` / `QuestionCancelledException`. `maxWait` gives up early and cancels the question.
- Models `Question`, `QuestionAnswer`, input class `QuestionOption`, enum `QuestionStatus`.

[0.1.2]: https://github.com/PocketAlert/pocketalert-php/releases/tag/v0.1.2
[0.1.1]: https://github.com/PocketAlert/pocketalert-php/releases/tag/v0.1.1
[0.1.0]: https://github.com/PocketAlert/pocketalert-php/releases/tag/v0.1.0
