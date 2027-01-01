<?php

declare(strict_types=1);

namespace InternetData\Tests;

use InternetData\Client;
use InternetData\Middleware\Core;
use InternetData\Middleware\Options as MwOptions;
use InternetData\Options;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * A base URL no request can be sent to is refused as the client is built: left to fail each call,
 * it let every visitor through a middleware. One that works is still taken.
 */
final class BaseUrlTest extends TestCase
{
    private const UNUSABLE = [
        'https://gateway.example.test:99999',
        'https://gateway.example.test:abc',
        'https://[x',
        ' http://127.0.0.1:8080',
        "http://127.0.0.1:8080\n",
        'api.internetdata.io',
        '127.0.0.1',
        '/relative',
        'http://',
        'ftp://gateway.example.test',
        '',
        // Guzzle 7 parses these hosts and then refuses to send to them.
        'http://%zz',
        'https://gateway.example.test ',
        'https://bücher.example',
        // And these, which failed every request instead: brackets round no IPv6 address,
        'https://[gateway]',
        'https://[127.0.0.1]',
        'https://[v1.gateway]',
        // a number with a trailing dot,
        'https://127.0.0.1.',
        'http://127.1..:8080',
        'https://0x7f000001.',
        // and a placeholder left in, or anything else holding a character curl takes in no host name.
        'https://$GATEWAY',
        'https://{gateway}',
        'https://<gateway>.example.test',
        'https://*.example.test',
        'https://one.example.test,two.example.test',
    ];

    // `https://api.example.test\@other.test` is the host other.test to Guzzle, with all before the `@`
    // a login, so the key went there. A tab or a line break before the `@` did the same.
    public function testABackslashOrAControlCharacterBeforeThePathIsRefusedAndTheUrlNeverSaid(): void
    {
        $stub = new Stub();
        foreach ([
            'https://api.example.test\@other.test',
            'https://api.example.test:8080\@other.test',
            'api.example.test\@other.test:8080',
            '//api.example.test\@other.test',
            'https://user:s3c\ret@gateway.example.test',
            'https://CORP\user:s3cret@gateway.example.test/prefix',
            "https://api.example.test\t@other.test",
            "https://api.example.test\n@other.test",
            "https://api.example.test\r@other.test",
            "https://api.example.test\x00@other.test",
            "https://us\ter:s3c\nret@gateway.example.test",
            "https://user:s3cret\x7F@gateway.example.test",
        ] as $baseUrl) {
            foreach ([
                'client' => static fn () => new Client(new Options(apiKey: 'k', baseUrl: $baseUrl)),
                'own HTTP client' => static fn () => new Client(
                    new Options(apiKey: 'k', baseUrl: $baseUrl, httpClient: $stub->client),
                ),
                'middleware core' => static fn () => new Core(
                    new MwOptions(apiKey: 'k', baseUrl: $baseUrl),
                    static fn (): string => '9.9.9.9',
                ),
            ] as $name => $build) {
                try {
                    $build();
                    self::fail("{$name} took " . json_encode($baseUrl));
                } catch (InvalidArgumentException $e) {
                    self::assertStringStartsWith('baseUrl has a backslash or a control character', $e->getMessage());
                    foreach (['s3c', 'ret@', 'example.test', 'CORP'] as $part) {
                        self::assertStringNotContainsString($part, $e->getMessage());
                    }
                    self::assertNull($e->getPrevious());
                }
            }
        }
        self::assertSame([], $stub->calls);

        // Percent-encoded in a login, or anywhere past the host, neither moves the host.
        foreach ([
            'https://CORP%5Cuser:p%09w@gateway.example.test',
            'https://gateway.example.test/pre\fix',
        ] as $baseUrl) {
            new Client(new Options(baseUrl: $baseUrl));
        }
    }

    public function testABaseUrlNoRequestCanBeSentToIsRefusedWhenBuilt(): void
    {
        foreach (self::UNUSABLE as $baseUrl) {
            foreach ([
                'client' => static fn () => new Client(new Options(baseUrl: $baseUrl)),
                'middleware core' => static fn () => new Core(
                    new MwOptions(apiKey: 'k', baseUrl: $baseUrl),
                    static fn (): string => '9.9.9.9',
                ),
            ] as $name => $build) {
                try {
                    $build();
                    self::fail("{$name} took " . json_encode($baseUrl));
                } catch (InvalidArgumentException $e) {
                    self::assertSame('baseUrl is not an http or https URL with a host', $e->getMessage());
                    self::assertNull($e->getPrevious());
                }
            }
        }
    }

    // `https://alice:123/456@host` is the host `alice`, port 123, and the key would go there.
    public function testAPasswordThatEndsTheHostEarlyIsRefusedWhenBuilt(): void
    {
        /** @var array{refused: list<string>, accepted: list<string>} $corpus */
        $corpus = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        )['baseUrlLogin'];
        $stub = new Stub();
        foreach ([
            ...$corpus['refused'],
            'alice:123/456@api.internetdata.io',
            '//alice:123/456@api.internetdata.io',
            'https://alice:123/@localhost',
            'https://alice:/@localhost',
            'https://alice:123/456@localhost',
            'https://alice:123/456/@api:8443',
            'https://alice:123/456/@gateway',
            'http://localhost:8080/v1/@edge',
            // No `@` past the host is taken, whatever its path reads as.
            'https://gateway.example.test/@v1',
            'https://gateway.example.test/v1/@edge',
            'https://gateway.example.test/a@b',
            'https://user:pass@gateway.example.test:8443/v1/@edge',
            'https://[::1]/@v1',
            'https://gateway.example.test/v1?to=a@b',
            'https://gateway.example.test#@',
            'https://alice:p@ss/w@gateway.example.test',
            // The password `p@123/@gw`: it read as a login and a path, and the key went to the host `123`.
            'https://alice:p@123/@gw',
            "https://alice:1\n/456@gateway.example.test",
            'https://alice:pa\\/ss@gateway.example.test',
        ] as $baseUrl) {
            foreach ([
                'client' => static fn () => new Client(new Options(apiKey: 'k', baseUrl: $baseUrl)),
                'own HTTP client' => static fn () => new Client(
                    new Options(apiKey: 'k', baseUrl: $baseUrl, httpClient: $stub->client),
                ),
                'middleware core' => static fn () => new Core(
                    new MwOptions(apiKey: 'k', baseUrl: $baseUrl),
                    static fn (): string => '9.9.9.9',
                ),
            ] as $name => $build) {
                try {
                    $build();
                    self::fail("{$name} took {$baseUrl}");
                } catch (InvalidArgumentException $e) {
                    foreach (['alice', '123', '456', 'internetdata.io', 'localhost'] as $part) {
                        self::assertStringNotContainsString($part, $e->getMessage(), "{$name} {$baseUrl}");
                    }
                }
            }
        }
        self::assertSame([], $stub->calls);

        foreach ([...$corpus['accepted'], 'https://gateway.example.test/%40v1'] as $baseUrl) {
            new Client(new Options(baseUrl: $baseUrl));
        }
    }

    public function testTheRefusalSaysHowToWriteAnAt(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('write an @ as %40');

        new Client(new Options(baseUrl: 'https://gateway.example.test/@v1'));
    }

    // Encode backslashes and control characters in a login so the host stays unambiguous.
    public function testALoginBeforeTheHostIsStillSentToThatHost(): void
    {
        foreach (['user:p%40ss', 'user:p@ss', 'user:pa%5Css', 'us%09er:pass'] as $login) {
            $stub = new Stub(['/9.9.9.9' => Stub::ok(Stub::answer('9.9.9.9'))]);
            $client = new Client(new Options(
                baseUrl: "https://{$login}@gateway.example.test",
                httpClient: $stub->client,
            ));

            $client->lookup('9.9.9.9');

            self::assertSame('gateway.example.test', $stub->requests[0]->getUri()->getHost(), $login);
        }
    }

    public function testNoBaseUrlGivenToTheMiddlewareIsTheDefault(): void
    {
        $core = new Core(new MwOptions(apiKey: 'k', baseUrl: null), static fn (): string => '9.9.9.9');

        self::assertFalse($core->blocking());
    }

    // Guzzle sends these over http, with no scheme or with another spelling of it.
    public function testABaseUrlGuzzleCanSendIsStillUsed(): void
    {
        $origin = new Origin(['blobBytes' => 3]);
        $authority = substr($origin->baseUrl, strlen('http://'));
        $port = substr($authority, strrpos($authority, ':') + 1);
        try {
            foreach ([
                $authority,
                "localhost:{$port}",
                "//{$authority}",
                "HTTP://{$authority}/",
                "http://user:pass@{$authority}",
            ] as $baseUrl) {
                $client = new Client(new Options(baseUrl: $baseUrl, retries: 0, timeout: 5));
                // The origin builds the link from the host it was asked as.
                self::assertStringEndsWith(":{$port}/blob", $client->database->downloadUrl('bogon_ip_v1', 'csvgz'));
            }
        } finally {
            $origin->stop();
        }
    }

    // A name keeps its trailing dot, which DNS allows, and `_`, and an address may be written short.
    public function testAHostThatCanBeSentToIsStillTaken(): void
    {
        foreach ([
            'https://api.example.com.',
            'http://my_service:8080',
            'http://127.1',
            'http://2130706433',
            'http://[::1]:8080',
            'https://[::ffff:127.0.0.1]',
            'https://[2001:DB8::1]/prefix',
        ] as $baseUrl) {
            new Client(new Options(baseUrl: $baseUrl));
        }
        $this->expectNotToPerformAssertions();
    }

    // A caller's own HTTP client may resolve a relative one, so only one that is no URL is refused.
    public function testACallersOwnHttpClientMayResolveARelativeBaseUrl(): void
    {
        $stub = new Stub(['/prefix/9.9.9.9' => Stub::ok(Stub::answer('9.9.9.9'))]);
        $client = new Client(new Options(baseUrl: '/prefix', httpClient: $stub->client));

        self::assertSame('9.9.9.9', $client->lookup('9.9.9.9')->ip);

        $this->expectException(InvalidArgumentException::class);
        new Client(new Options(baseUrl: 'https://gateway.example.test:99999', httpClient: $stub->client));
    }
}
