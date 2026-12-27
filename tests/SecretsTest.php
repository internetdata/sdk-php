<?php

declare(strict_types=1);

namespace InternetData\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use InternetData\Client;
use InternetData\ErrorKind;
use InternetData\InternetDataException;
use InternetData\Middleware\Core;
use InternetData\Middleware\Options as MwOptions;
use InternetData\Options;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * What an app sees when it dumps the client or a failure: never the API key, a login in the base
 * URL, a token or a signed download link. A stack trace records arguments here, as it does wherever
 * `zend.exception_ignore_args` is off.
 */
final class SecretsTest extends TestCase
{
    private const SECRETS = ['k3y-secret', 'l0gin-secret', 't0ken-secret', 's1gnature'];

    private string $recorded = '';

    protected function setUp(): void
    {
        $this->recorded = (string) ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDown(): void
    {
        ini_set('zend.exception_ignore_args', $this->recorded);
    }

    public function testNoDumpOfTheClientOrItsPartsShowsTheKeyOrALogin(): void
    {
        $options = new Options(apiKey: 'k3y-secret', baseUrl: 'https://user:l0gin-secret@gateway.example.test');
        $client = new Client($options);
        $core = new Core(
            new MwOptions(apiKey: 'k3y-secret', baseUrl: 'https://user:l0gin-secret@gateway.example.test'),
            static fn (): string => '9.9.9.9',
        );
        $api = (new \ReflectionProperty($client, 'lookupApi'))->getValue($client);
        foreach ([
            'client' => $client,
            'oauth' => $client->oauth,
            'database' => $client->database,
            'configuration' => $api->getConfig(),
            'middleware core' => $core,
        ] as $name => $value) {
            self::assertHidden($name, self::dumps($value) + [
                'var_export' => @var_export($value, true),
                '(array)' => print_r((array) $value, true),
            ]);
        }
        // The options hold both as the public properties the app set, which only a dump can leave out.
        self::assertHidden('options', self::dumps($options));
    }

    public function testADumpOfOptionsShowsNoPasswordPastedUnencoded(): void
    {
        foreach (['/', '?', '#'] as $character) {
            $baseUrl = "https://user:pa{$character}l0gin-secret@gateway.example.test";
            self::assertHidden($character, self::dumps(new Options(baseUrl: $baseUrl))
                + self::dumps(new MwOptions(baseUrl: $baseUrl)));
        }
    }

    public function testATokenAnswerThatCannotBeReadLeavesNoTokenInItsError(): void
    {
        $stub = new Stub(['/oauth/token' => ['status' => 200, 'body' => '{"access_token":"t0ken-secret",']]);
        $client = new Client(new Options(httpClient: $stub->client));
        $e = self::failure(static fn () => $client->oauth->exchangeRefreshToken('cid', 'mo_rt_x'));

        self::assertSame(ErrorKind::ServerError, $e->kind);
        self::assertHidden('exchange', self::dumps($e) + ['(string)' => (string) $e]);
        self::assertCount(1, $stub->calls, 'never retried');
    }

    public function testALoginInTheBaseUrlIsStillSentAndNeverPutInTheAuthorizationUrl(): void
    {
        $stub = new Stub(['/9.9.9.9' => Stub::ok(Stub::answer('9.9.9.9'))]);
        $client = new Client(new Options(
            apiKey: 'k3y-secret',
            baseUrl: 'https://user:l0gin-secret@gateway.example.test',
            httpClient: $stub->client,
        ));

        $client->lookup('9.9.9.9');

        self::assertSame('user:l0gin-secret', $stub->requests[0]->getUri()->getUserInfo());
        self::assertSame('Bearer k3y-secret', $stub->requests[0]->getHeaderLine('Authorization'));
        self::assertStringStartsWith(
            'https://gateway.example.test/oauth/authorize?',
            $client->oauth->authorizationUrl('cid', 'https://app.example.test/cb', 'challenge'),
        );
    }

    public function testNoDumpOfAFailedCallsErrorShowsTheKeyALoginOrAToken(): void
    {
        // As Guzzle 7 words a failed connection: with the URL, login and all, and the request held.
        $handler = static function (RequestInterface $request): PromiseInterface {
            if (str_contains($request->getUri()->getPath(), 'oauth')) {
                return Create::promiseFor(new Response(400, [], '{"error":"invalid_grant"}'));
            }
            return Create::rejectionFor(new ConnectException(
                'cURL error 7: Failed to connect for ' . $request->getUri(),
                $request,
            ));
        };
        $client = new Client(new Options(
            apiKey: 'k3y-secret',
            baseUrl: 'https://user:l0gin-secret@gateway.example.test',
            retries: 1,
            httpClient: new GuzzleClient(['handler' => HandlerStack::create($handler)]),
        ));
        $calls = [
            'lookup' => static fn () => $client->lookup('9.9.9.9'),
            'lookupAsn' => static fn () => $client->lookupAsn(1),
            'lookupDomain' => static fn () => $client->lookupDomain('example.com'),
            'myIp' => static fn () => $client->myIp(),
            'myEntitlement' => static fn () => $client->myEntitlement(),
            'lookupBatch' => static fn () => throw $client->lookupBatch(['9.9.9.9'])['9.9.9.9'],
            'list' => static fn () => $client->database->list(),
            'downloadUrl' => static fn () => $client->database->downloadUrl('bogon_ip_v1', 'csvgz'),
            'metadata (oauth)' => static fn () => $client->oauth->metadata(),
            'exchangeRefreshToken' => static fn () => $client->oauth->exchangeRefreshToken('cid', 't0ken-secret'),
            'exchangeAuthorizationCode' => static fn ()
                => $client->oauth->exchangeAuthorizationCode('cid', 't0ken-secret', 't0ken-secret', 'https://a.test'),
            'revoke' => static fn () => $client->oauth->revoke('cid', 't0ken-secret'),
        ];
        foreach ($calls as $name => $call) {
            $e = self::failure($call);
            self::assertHidden($name, self::dumps($e) + ['(string)' => (string) $e]);
        }
        $e = self::failure($calls['lookup']);
        self::assertSame(ErrorKind::Network, $e->kind);
        self::assertStringContainsString('gateway.example.test/9.9.9.9', $e->getMessage());
        self::assertInstanceOf(ConnectException::class, $e->getPrevious());
        self::assertSame([], $e->getPrevious()->getRequest()->getHeader('Authorization'));
    }

    public function testARefusedBaseUrlShowsNeitherTheKeyNorALogin(): void
    {
        foreach ([
            'https://user:l0gin-secret@[x',
            'https://user:l0gin-secret@gateway.example.test:99999',
        ] as $baseUrl) {
            foreach ([
                'client' => static fn () => new Client(new Options(apiKey: 'k3y-secret', baseUrl: $baseUrl)),
                'middleware core' => static fn () => new Core(
                    new MwOptions(apiKey: 'k3y-secret', baseUrl: $baseUrl),
                    static fn (): string => '9.9.9.9',
                ),
            ] as $name => $build) {
                try {
                    $build();
                    self::fail("{$name} took {$baseUrl}");
                } catch (\InvalidArgumentException $e) {
                    self::assertHidden($name, self::dumps($e) + ['(string)' => (string) $e]);
                    // A reporter that reads a trace's objects by their properties reads the key too.
                    foreach ($e->getTrace() as $frame) {
                        foreach ($frame['args'] ?? [] as $arg) {
                            self::assertNotInstanceOf(Options::class, $arg, $name);
                            self::assertNotInstanceOf(MwOptions::class, $arg, $name);
                        }
                    }
                }
            }
        }
    }

    public function testAPasswordPastTheHostIsInNoFailure(): void
    {
        foreach (['/', '?', '#'] as $character) {
            // Read as the host `user`, port 12, then a path, query or fragment holding the password.
            $baseUrl = "https://user:12{$character}l0gin-secret@gateway.example.test";
            // As Guzzle 7 words a refused connection, the host, port and URL all quoted.
            $handler = static function (RequestInterface $request): PromiseInterface {
                return Create::rejectionFor(new ConnectException(
                    'cURL error 7: Failed to connect to user port 12 for ' . $request->getUri(),
                    $request,
                ));
            };
            $client = new Client(new Options(
                apiKey: 'k3y-secret',
                baseUrl: $baseUrl,
                retries: 1,
                httpClient: new GuzzleClient(['handler' => HandlerStack::create($handler)]),
            ));
            foreach ([
                'lookup' => static fn () => $client->lookup('9.9.9.9'),
                'lookupAsn' => static fn () => $client->lookupAsn(1),
                'lookupDomain' => static fn () => $client->lookupDomain('example.com'),
                'myIp' => static fn () => $client->myIp(),
                'myEntitlement' => static fn () => $client->myEntitlement(),
                'lookupBatch' => static fn () => throw $client->lookupBatch(['9.9.9.9'])['9.9.9.9'],
                'list' => static fn () => $client->database->list(),
                'downloadUrl' => static fn () => $client->database->downloadUrl('bogon_ip_v1', 'csvgz'),
                'oauth metadata' => static fn () => $client->oauth->metadata(),
                'revoke' => static fn () => $client->oauth->revoke('cid', 't0ken-secret'),
            ] as $name => $call) {
                $e = self::failure($call);
                self::assertSame(ErrorKind::Network, $e->kind, "{$character} {$name}");
                $shown = self::dumps($e) + ['(string)' => (string) $e];
                self::assertHidden("{$character} {$name}", $shown);
                foreach ($shown as $form => $text) {
                    self::assertStringNotContainsString('port 12', $text, "{$character} {$name} {$form}");
                }
            }
        }
    }

    // The same, through Guzzle's own transport: cURL quotes the URL in what it says of a failure.
    public function testAPasswordPastTheHostIsNotInCurlsAccountOfAFailure(): void
    {
        $client = new Client(new Options(baseUrl: 'http://127.0.0.1:1/l0gin-secret@gateway', retries: 0));
        $e = self::failure(static fn () => $client->lookup('9.9.9.9'));

        self::assertSame(ErrorKind::Network, $e->kind);
        self::assertHidden('curl', self::dumps($e) + ['(string)' => (string) $e]);
    }

    public function testAnAtInABaseUrlsPathIsStillUsed(): void
    {
        $stub = new Stub(['/@v1/9.9.9.9' => [
            ['status' => 401, 'body' => ['error' => 'unknown API key']],
        ]]);
        $client = new Client(new Options(baseUrl: 'https://gateway.example.test/@v1', httpClient: $stub->client));

        $e = self::failure(static fn () => $client->lookup('9.9.9.9'));

        self::assertSame(['/@v1/9.9.9.9'], $stub->calls);
        self::assertSame('unknown API key', $e->getMessage(), 'what the server says is kept');
        self::assertStringStartsWith(
            'https://gateway.example.test/@v1/oauth/authorize?',
            $client->oauth->authorizationUrl('cid', 'https://app.example.test/cb', 'challenge'),
        );
    }

    // Sensitive, so the trace holds nothing of this test's own: its closures carry the stub, and with
    // it the very text each assertion looks for.
    private static function failure(#[\SensitiveParameter] callable $call): InternetDataException
    {
        try {
            $call();
        } catch (InternetDataException $e) {
            return $e;
        }
        self::fail('the call did not fail');
    }

    /** @return array<string, string> */
    private static function dumps(mixed $value): array
    {
        ob_start();
        var_dump($value);
        $dumped = (string) ob_get_clean();
        return ['var_dump' => $dumped, 'print_r' => print_r($value, true)];
    }

    /** @param array<string, string> $forms */
    private static function assertHidden(string $what, array $forms): void
    {
        $shown = [];
        foreach ($forms as $form => $text) {
            foreach (self::SECRETS as $secret) {
                if (str_contains($text, $secret)) {
                    $shown[] = "{$form}: {$secret}";
                }
            }
        }
        self::assertSame([], $shown, $what);
    }
}
