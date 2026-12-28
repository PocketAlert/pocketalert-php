<?php

declare(strict_types=1);

namespace PocketAlert\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PocketAlert\Client;
use PocketAlert\Exception\ApiException;
use PocketAlert\Exception\ConfigurationException;
use PocketAlert\Exception\PocketAlertException;
use PocketAlert\Tests\TestCase;

final class ClientTest extends TestCase
{
    private const ENV = ['POCKETALERT_API_KEY', 'POCKETALERT_BASE_URL'];

    /** @var array<string, array{env: string|false, _ENV: mixed, _SERVER: mixed}> */
    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (self::ENV as $name) {
            $this->savedEnv[$name] = ['env' => getenv($name), '_ENV' => $_ENV[$name] ?? null, '_SERVER' => $_SERVER[$name] ?? null];
            self::setEnv($name, null);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $name => $saved) {
            putenv($saved['env'] === false ? $name : "{$name}={$saved['env']}");
            self::restore($_ENV, $name, $saved['_ENV']);
            self::restore($_SERVER, $name, $saved['_SERVER']);
        }
    }

    public function testSendsApiKeyAsTokenHeader(): void
    {
        $client = $this->client([self::json([])], apiKey: 'key-123');
        $client->messages->usage();

        $request = $this->request();
        self::assertSame('key-123', $request->getHeaderLine('Token'));
        self::assertFalse($request->hasHeader('Authorization'));
    }

    public function testDoesNotFollowRedirects(): void
    {
        $client = $this->client([new Response(302, ['Location' => 'https://other.test/']), self::json([])]);

        try {
            $client->messages->usage();
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(302, $e->statusCode);
            self::assertCount(1, $this->history);
        }
    }

    public function testSendsBearerTokenAsAuthorizationHeader(): void
    {
        $client = $this->client([self::json([])], apiKey: null, bearerToken: 'jwt.token.value');
        $client->messages->usage();

        $request = $this->request();
        self::assertSame('Bearer jwt.token.value', $request->getHeaderLine('Authorization'));
        self::assertFalse($request->hasHeader('Token'));
    }

    public function testExplicitBearerTokenDoesNotPickUpEnvApiKey(): void
    {
        self::setEnv('POCKETALERT_API_KEY', 'env-key');
        $client = $this->client([self::json([])], apiKey: null, bearerToken: 'jwt');
        $client->messages->usage();

        self::assertFalse($this->request()->hasHeader('Token'));
    }

    public function testSendsUserAgentAndAccept(): void
    {
        $client = $this->client([self::json([])]);
        $client->messages->usage();

        $request = $this->request();
        self::assertSame('pocketalert-php/' . Client::VERSION, $request->getHeaderLine('User-Agent'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('https://api.pocketalert.app/v1/messages/usage', (string) $request->getUri());
    }

    public function testFallsBackToEnvironment(): void
    {
        self::setEnv('POCKETALERT_API_KEY', 'env-key');
        self::setEnv('POCKETALERT_BASE_URL', 'http://localhost:8080/');

        $client = new Client(httpClient: $this->guzzle([self::json([])]));
        $client->messages->usage();

        $request = $this->request();
        self::assertSame('env-key', $request->getHeaderLine('Token'));
        self::assertSame('http://localhost:8080/v1/messages/usage', (string) $request->getUri());
    }

    public function testReadsEnvironmentFromGetenvOnly(): void
    {
        putenv('POCKETALERT_API_KEY=getenv-key');

        $client = new Client(httpClient: $this->guzzle([self::json([])]));
        $client->messages->usage();

        self::assertSame('getenv-key', $this->request()->getHeaderLine('Token'));
    }

    public function testStripsTrailingSlashFromBaseUrl(): void
    {
        $client = $this->client([self::json([])], baseUrl: 'https://example.test/api//');
        $client->messages->usage();

        self::assertSame('https://example.test/api/v1/messages/usage', (string) $this->request()->getUri());
    }

    public function testMissingCredentialsFailImmediately(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('POCKETALERT_API_KEY');

        new Client();
    }

    public function testEmptyStringCredentialsCountAsMissing(): void
    {
        $this->expectException(PocketAlertException::class);

        new Client(apiKey: '', bearerToken: '');
    }

    public function testRejectsInvalidBaseUrl(): void
    {
        $this->expectException(ConfigurationException::class);

        new Client(apiKey: 'k', baseUrl: 'api.pocketalert.app');
    }

    public function testRejectsInvalidTimeoutAndRetries(): void
    {
        try {
            new Client(apiKey: 'k', timeout: 0);
            self::fail('Expected a ConfigurationException for timeout');
        } catch (ConfigurationException) {
        }

        $this->expectException(ConfigurationException::class);
        new Client(apiKey: 'k', maxRetries: -1);
    }

    public function testDefaultHeadersAreSentAndCanOverrideBuiltIns(): void
    {
        $client = $this->client([self::json([])], defaultHeaders: ['X-Trace' => 'abc', 'user-agent' => 'my-app/1.0']);
        $client->messages->usage();

        $request = $this->request();
        self::assertSame('abc', $request->getHeaderLine('X-Trace'));
        self::assertSame(['my-app/1.0'], $request->getHeader('User-Agent'));
    }

    public function testPassesTimeoutPerRequest(): void
    {
        $client = $this->client([self::json([])], timeout: 5.5);
        $client->messages->usage();

        self::assertSame(5.5, $this->requestOptions()['timeout']);
    }

    public function testExposesServices(): void
    {
        $client = new Client(apiKey: 'k');

        self::assertInstanceOf(\PocketAlert\Resource\Messages::class, $client->messages);
        self::assertInstanceOf(\PocketAlert\Resource\ScheduledMessages::class, $client->scheduledMessages);
        self::assertInstanceOf(\PocketAlert\Resource\Applications::class, $client->applications);
        self::assertInstanceOf(\PocketAlert\Resource\Devices::class, $client->devices);
        self::assertInstanceOf(\PocketAlert\Resource\Webhooks::class, $client->webhooks);
        self::assertInstanceOf(\PocketAlert\Resource\ApiKeys::class, $client->apiKeys);
    }

    public function testVersionMatchesChangelog(): void
    {
        $changelog = (string) file_get_contents(__DIR__ . '/../../CHANGELOG.md');

        self::assertStringContainsString('## [' . Client::VERSION . ']', $changelog);
    }

    private static function setEnv(string $name, ?string $value): void
    {
        if ($value === null) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);

            return;
        }

        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    /**
     * @param array<array-key, mixed> $target
     */
    private static function restore(array &$target, string $name, mixed $value): void
    {
        if ($value === null) {
            unset($target[$name]);
        } else {
            $target[$name] = $value;
        }
    }
}
