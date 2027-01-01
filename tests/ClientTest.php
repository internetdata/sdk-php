<?php

declare(strict_types=1);

namespace InternetData\Tests;

use Error;
use GuzzleHttp\RequestOptions;
use InternetData\Client;
use InternetData\ErrorKind;
use InternetData\InternetDataException;
use InternetData\Options;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PHP-specific API surface, as distinct from the shared conformance corpus
 * in ConformanceTest.
 */
final class ClientTest extends TestCase
{
    /**
     * The key is optional because what this API serves without a license is a
     * product decision, and a client that could not be built without one would
     * have to change shape to follow it. What must never go out is
     * `Authorization: Bearer ` with nothing after it, which reads as a wrong key
     * rather than as none.
     */
    public function testAKeylessClientSendsNoAuthorizationHeader(): void
    {
        foreach ([new Options(), new Options(apiKey: ''), new Options(apiKey: '   '), new Options(apiKey: "\t")] as $i => $options) {
            $stub = new Stub([Stub::LIST => Stub::ok(['databases' => []])]);
            $client = new Client(new Options(
                apiKey: $options->apiKey(),
                httpClient: $stub->client,
            ));

            $client->database->list();

            self::assertFalse($stub->requests[0]->hasHeader('Authorization'), "case {$i}");
        }
    }

    public function testUnusableSettingsAreRefusedWhereTheyAreSet(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Options(apiKey: 'k', retries: -1);
    }

    public function testAKeyHoldingAControlCharacterIsRefusedWhereItIsSet(): void
    {
        foreach (["k\ney", "k\x01ey", "key\r\nX-Injected: 1", "k\x7Fey"] as $apiKey) {
            try {
                new Options(apiKey: $apiKey);
                self::fail('accepted ' . json_encode($apiKey));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAKeyIsSentWithoutTheBlanksAroundIt(): void
    {
        $stub = new Stub([Stub::LIST => Stub::ok(['databases' => []])]);
        $client = new Client(new Options(apiKey: " secret-key\t", httpClient: $stub->client));

        $client->database->list();

        self::assertSame('Bearer secret-key', $stub->requests[0]->getHeaderLine('Authorization'));
    }

    // Deleting the auth header passed a whole suite in another language until
    // something asserted the wire.
    public function testTheKeyReachesTheWireAsABearerToken(): void
    {
        $stub = new Stub([Stub::LIST => Stub::ok(['databases' => []])]);

        self::client($stub)->database->list();

        self::assertSame('Bearer secret-key', $stub->requests[0]->getHeaderLine('Authorization'));
        self::assertStringContainsString('internetdata-php/', $stub->requests[0]->getHeaderLine('User-Agent'));
    }

    // A release installs under its tag's name, so composer reports `v2.10.1`:
    // through 2.10.1 the header read `internetdata-php/v2.10.1`.
    public function testTheUserAgentNamesTheVersionWithoutTheTagsV(): void
    {
        $bare = new \ReflectionMethod(Client::class, 'bare');
        $cases = ['v9.8.7' => '9.8.7', '9.8.7' => '9.8.7', 'dev-main' => 'dev-main', 'dev' => 'dev'];
        foreach ($cases as $pretty => $want) {
            self::assertSame($want, $bare->invoke(null, $pretty), $pretty);
        }
    }

    // The digests nest under `checksums`. Reading a top-level `sha256` returns
    // nothing against a perfectly healthy API, which is how nodejs 1.0.x shipped.
    public function testChecksumsAreUnwrappedFromTheirEnvelope(): void
    {
        $digests = [
            'md5' => str_repeat('a', 32),
            'sha1' => str_repeat('b', 40),
            'sha256' => str_repeat('c', 64),
            'sha512' => str_repeat('d', 128),
        ];
        $stub = new Stub([Stub::CHECKSUM => Stub::ok([
            'id' => 'bogon_ip_v1',
            'format' => 'mmdb',
            'checksums' => $digests,
        ])]);

        $got = self::client($stub)->database->checksums('bogon_ip_v1', 'mmdb');

        self::assertSame($digests['md5'], $got->md5);
        self::assertSame($digests['sha1'], $got->sha1);
        self::assertSame($digests['sha256'], $got->sha256);
        self::assertSame($digests['sha512'], $got->sha512);
        self::assertSame(['id' => 'bogon_ip_v1', 'format' => 'mmdb'], $stub->queryOf(0));
    }

    public function testMetadataCarriesTheSizeATransferIsBudgetedAgainst(): void
    {
        $stub = new Stub([Stub::METADATA => Stub::ok([
            'id' => 'bogon_ip_v1',
            'update_freq' => 'daily',
            'updated' => '2026-09-04',
            'entries' => 1234,
            'schema' => ['csvgz' => [
                ['name' => 'range', 'type' => 'string', 'description' => 'CIDR'],
                ['name' => 'note', 'type' => 'string'],
            ]],
            'sample' => ['csvgz' => [['range' => '10.0.0.0/8', 'note' => 'private']]],
            'size' => ['csvgz' => 760, 'mmdb' => 3524],
        ])]);

        $got = self::client($stub)->database->metadata('bogon_ip_v1');

        self::assertSame('bogon_ip_v1', $got->id);
        self::assertSame('daily', $got->updateFreq);
        self::assertSame('2026-09-04', $got->updated->format('Y-m-d'));
        self::assertSame(1234, $got->entries);
        self::assertSame(['csvgz' => 760, 'mmdb' => 3524], $got->size);
        self::assertSame('range', $got->schema['csvgz'][0]->name);
        self::assertSame('CIDR', $got->schema['csvgz'][0]->description);
        self::assertNull($got->schema['csvgz'][1]->description, 'an absent description must not become empty');
        self::assertSame([['range' => '10.0.0.0/8', 'note' => 'private']], $got->sample['csvgz']);
    }

    public function testMetadataWithoutOptionalMembersDoesNotInventThem(): void
    {
        $stub = new Stub([Stub::METADATA => Stub::ok([
            'id' => 'bogon_asn_v1',
            'updated' => '2026-09-04',
            'entries' => 7,
            // An empty object: PHP's own [] would go out as a JSON list.
            'schema' => new \stdClass(),
            'size' => ['csvgz' => 264],
        ])]);

        $got = self::client($stub)->database->metadata('bogon_asn_v1');

        self::assertNull($got->updateFreq);
        self::assertSame([], $got->sample);
        self::assertSame([], $got->schema);
    }

    public function testDownloadsCarryTheRefusalsThatExplainWhyItStoppedWorking(): void
    {
        $stub = new Stub([Stub::DOWNLOADS => Stub::ok(['downloads' => [
            [
                'dataset_id' => 'bogon_ip_v1',
                'format' => 'mmdb',
                'outcome' => 'ok',
                'sample' => false,
                'open' => true,
                'bytes' => 3524,
                'http_status' => 302,
                'apikey_id' => 'ak_1',
                'client_ip' => '203.0.113.7',
                'user_agent' => 'internetdata-php/1.0.0',
                'created' => '2026-09-04T10:11:12Z',
            ],
            [
                'dataset_id' => 'tor_ip_v1',
                'format' => 'csvgz',
                'outcome' => 'denied',
                'sample' => true,
                'open' => false,
                'bytes' => null,
                'http_status' => 403,
                'apikey_id' => null,
                'client_ip' => null,
                'user_agent' => null,
                'created' => '2026-09-04T10:11:13Z',
            ],
        ]])]);

        $got = self::client($stub)->database->downloads(25);

        self::assertCount(2, $got);
        self::assertSame('bogon_ip_v1', $got[0]->databaseId);
        self::assertSame(3524, $got[0]->bytes);
        self::assertSame('ak_1', $got[0]->apiKeyId);
        self::assertSame('2026-09-04 10:11:12', $got[0]->created->format('Y-m-d H:i:s'));
        self::assertSame('denied', $got[1]->outcome);
        self::assertNull($got[1]->bytes, 'a refusal moved no bytes, which is not the same as zero');
        self::assertNull($got[1]->apiKeyId);
        self::assertSame([false, true], [$got[0]->sample, $got[1]->sample]);
        self::assertSame([true, false], [$got[0]->open, $got[1]->open]);
        self::assertSame(['limit' => '25'], $stub->queryOf(0));
    }

    public function testDownloadUrlHandsBackTheLinkWithoutFollowingIt(): void
    {
        $link = 'https://example-storage.invalid/bogon_ip_v1.mmdb?X-Amz-Signature=deadbeef';
        $stub = new Stub([Stub::DOWNLOAD => ['status' => 302, 'headers' => ['Location' => $link]]]);

        $got = self::client($stub)->database->downloadUrl('bogon_ip_v1', 'mmdb');

        self::assertSame($link, $got);
        self::assertSame([Stub::DOWNLOAD], $stub->calls, 'the redirect was chased');
        self::assertSame(['id' => 'bogon_ip_v1', 'format' => 'mmdb'], $stub->queryOf(0));
    }

    public function testARedirectWithNoLocationIsAServerFaultRatherThanAnEmptyUrl(): void
    {
        foreach ([[], ['Location' => '']] as $headers) {
            $stub = new Stub([Stub::DOWNLOAD => ['status' => 302, 'headers' => $headers]]);

            try {
                self::client($stub, retries: 2)->database->downloadUrl('bogon_ip_v1', 'mmdb');
                self::fail('an empty link was handed out');
            } catch (InternetDataException $e) {
                self::assertSame(ErrorKind::ServerError, $e->kind);
                self::assertSame(302, $e->status);
            }
            self::assertCount(3, $stub->calls, 'retried like an outage');
        }
    }

    // A transfer can be started from a whole http or https URL alone, and the link authorizes itself,
    // so the error for any other never says it.
    public function testARedirectToNoWholeUrlIsTheSameFaultAndIsNeverSaid(): void
    {
        foreach ([
            '/dl/x?sig=s1gnature',
            '//storage.example.test/x?sig=s1gnature',
            'x?sig=s1gnature',
            'storage.example.test:443/x?sig=s1gnature',
            'https:/x?sig=s1gnature',
            'https:x?sig=s1gnature',
            'https:///x?sig=s1gnature',
            'https://u@/x?sig=s1gnature',
            'https://storage.example.test:99999/x?sig=s1gnature',
            'ftp://storage.example.test/x?sig=s1gnature',
        ] as $link) {
            $stub = new Stub([Stub::DOWNLOAD => ['status' => 302, 'headers' => ['Location' => $link]]]);
            $database = self::client($stub, retries: 2)->database;

            foreach ([
                'downloadUrl' => static fn () => $database->downloadUrl('bogon_ip_v1', 'mmdb'),
                'downloadBytes' => static fn () => $database->downloadBytes('bogon_ip_v1', 'mmdb'),
            ] as $name => $call) {
                $stub->calls = [];
                try {
                    $call();
                    self::fail("{$name} took {$link}");
                } catch (InternetDataException $e) {
                    self::assertSame([ErrorKind::ServerError, 302], [$e->kind, $e->status], "{$name}: {$link}");
                    self::assertStringNotContainsString('s1gnature', (string) $e, "{$name}: {$link}");
                }
                self::assertSame(array_fill(0, 3, Stub::DOWNLOAD), $stub->calls, "{$name}: {$link}");
            }
        }
    }

    public function testAWholeUrlOfAnySpellingIsHandedBack(): void
    {
        foreach (['http://h', 'HTTPS://Storage.example.test/x?a=1', 'https://u:p@[::1]:9000/x'] as $link) {
            $stub = new Stub([Stub::DOWNLOAD => ['status' => 302, 'headers' => ['Location' => $link]]]);

            self::assertSame($link, self::client($stub)->database->downloadUrl('bogon_ip_v1', 'mmdb'));
        }
    }

    /**
     * Honored as given, 9223372036854775807 overflowed its milliseconds into a
     * float and the call died with a raw TypeError, and 2147484 held it for 24.8
     * days, from the API and object storage alike (2.2.1, measured 2026-09-25).
     * Past 2**31 - 1 ms it waits the backoff instead, still a rate limit.
     */
    public function testARetryAfterPastTheBoundWaitsTheBackoff(): void
    {
        $cases = [
            '2147483' => 2_147_483_000,
            '2147484' => 250,
            '9223372036854775' => 250,
            '9223372036854775807' => 250,
            '00' . PHP_INT_MAX => 250,
        ];
        foreach ($cases as $retryAfter => $delay) {
            $throttled = [
                'status' => 429,
                'headers' => ['Retry-After' => (string) $retryAfter],
                'body' => ['rc' => 'RATE_LIMITED'],
            ];
            $stub = new Stub([
                Stub::LIST => [$throttled, Stub::ok(['databases' => []])],
                Stub::DOWNLOAD => [
                    'status' => 302,
                    'headers' => ['Location' => 'https://storage.invalid/blob'],
                ],
                '/blob' => [$throttled, ['status' => 200, 'body' => 'payload']],
            ]);
            $client = self::client($stub, retries: 1);

            self::assertSame([], $client->database->list(), "API, Retry-After: {$retryAfter}");
            $bytes = $client->database->downloadBytes('bogon_ip_v1', 'csvgz');
            self::assertSame('payload', $bytes, "object storage, Retry-After: {$retryAfter}");
            // The list and its retry, then the 302, the blob and the blob's retry.
            self::assertSame([0, $delay, 0, 0, $delay], $stub->delays, "Retry-After: {$retryAfter}");
        }
    }

    /**
     * The date parser reads English as well as dates, so a value that is neither
     * a count of seconds nor an HTTP date held the call: `-1` an hour, `x` eleven
     * hours, `tomorrow` until midnight, from the API and object storage alike
     * (2.4.1, measured 2026-10-07). It is a spent quota, as a word always was.
     */
    public function testARetryAfterThatIsNeitherSecondsNorAnHttpDateIsASpentQuota(): void
    {
        $invalidDays = ['Sun, 31 Nov 2099 08:49:37 GMT', 'Mon, 30 Feb 2099 08:49:37 GMT', 'Sun Nov 31 08:49:37 2099'];
        $overflow = ['9223372036854775808', '18446744073709551616', '99999999999999999999'];
        foreach (['-1', 'x', 'tomorrow', '+1 day', 'noon', 'next week', 'soon', '1e400', ...$invalidDays, ...$overflow] as $retryAfter) {
            $refused = [
                'status' => 429,
                'headers' => ['Retry-After' => $retryAfter],
                'body' => ['rc' => 'RATE_LIMITED'],
            ];
            $stub = new Stub([
                Stub::LIST => $refused,
                Stub::DOWNLOAD => [
                    'status' => 302,
                    'headers' => ['Location' => 'https://storage.invalid/blob'],
                ],
                '/blob' => $refused,
            ]);
            $client = self::client($stub, retries: 2);
            $calls = [
                'API' => static fn () => $client->database->list(),
                'object storage' => static fn () => $client->database->downloadBytes('bogon_ip_v1', 'csvgz'),
            ];
            foreach ($calls as $from => $call) {
                try {
                    $call();
                    self::fail("{$from}, Retry-After: {$retryAfter}: answered");
                } catch (InternetDataException $e) {
                    self::assertSame(ErrorKind::QuotaExceeded, $e->kind, "{$from}, Retry-After: {$retryAfter}");
                    self::assertNull($e->retryAfterSeconds, "{$from}, Retry-After: {$retryAfter}");
                }
            }
            // One request each, never retried: the list, then the link and the blob.
            self::assertSame([Stub::LIST, Stub::DOWNLOAD, '/blob'], $stub->calls, "Retry-After: {$retryAfter}");
        }
    }

    // A day of the week that did not match the date moved it to that day, days past the date.
    public function testARetryAfterDateIsReadByItsNumbersNotItsDayOfTheWeek(): void
    {
        $when = time() + 3600;
        $wrong = $when + 2 * 86400;
        foreach ([
            'IMF-fixdate' => gmdate('D', $wrong) . gmdate(', d M Y H:i:s \G\M\T', $when),
            'RFC 850' => gmdate('l', $wrong) . gmdate(', d-M-y H:i:s \G\M\T', $when),
            'asctime' => gmdate('D ', $wrong) . gmdate('M ', $when) . sprintf('%2d', (int) gmdate('j', $when))
                . gmdate(' H:i:s Y', $when),
        ] as $form => $retryAfter) {
            $stub = new Stub([Stub::LIST => [
                'status' => 429,
                'headers' => ['Retry-After' => $retryAfter],
                'body' => ['rc' => 'RATE_LIMITED'],
            ]]);
            try {
                self::client($stub, retries: 0)->database->list();
                self::fail("{$form}: answered");
            } catch (InternetDataException $e) {
                self::assertGreaterThanOrEqual(3590, $e->retryAfterSeconds, "{$form}: {$retryAfter}");
                self::assertLessThanOrEqual(3600, $e->retryAfterSeconds, "{$form}: {$retryAfter}");
            }
        }
    }

    /**
     * Every form RFC 9110 has a recipient accept is a throttle, read as GMT. An
     * asctime date says no zone, and was read in the process's default one.
     */
    public function testEveryFormOfHttpDateIsReadAsGmt(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Asia/Karachi');
        try {
            $when = time() + 120;
            $forms = [
                'IMF-fixdate' => gmdate('D, d M Y H:i:s \G\M\T', $when),
                'RFC 850' => gmdate('l, d-M-y H:i:s \G\M\T', $when),
                'asctime' => gmdate('D M ', $when) . sprintf('%2d', (int) gmdate('j', $when))
                    . gmdate(' H:i:s Y', $when),
            ];
            foreach ($forms as $form => $retryAfter) {
                $stub = new Stub([Stub::LIST => [
                    'status' => 429,
                    'headers' => ['Retry-After' => $retryAfter],
                    'body' => ['rc' => 'RATE_LIMITED'],
                ]]);
                try {
                    self::client($stub, retries: 0)->database->list();
                    self::fail("{$form}: answered");
                } catch (InternetDataException $e) {
                    self::assertSame(ErrorKind::RateLimited, $e->kind, "{$form}: {$retryAfter}");
                    self::assertGreaterThanOrEqual(115, $e->retryAfterSeconds, "{$form}: {$retryAfter}");
                    self::assertLessThanOrEqual(120, $e->retryAfterSeconds, "{$form}: {$retryAfter}");
                }
            }
        } finally {
            date_default_timezone_set($zone);
        }
    }

    /**
     * Read after the retried attempt, an answer that was not the shape the models
     * declare escaped as a raw TypeError or InvalidArgumentException, and one that
     * was not JSON at all was never retried (2.4.1, measured 2026-10-07). The
     * download link's answer was still read after its attempt, and sent once,
     * through 2.4.2.
     */
    public function testAnAnswerACallCannotReadIsARetriedServerError(): void
    {
        $calls = [
            Stub::LIST => static fn (Client $c) => $c->database->list(),
            Stub::METADATA => static fn (Client $c) => $c->database->metadata('bogon_ip_v1'),
            Stub::CHECKSUM => static fn (Client $c) => $c->database->checksums('bogon_ip_v1', 'csvgz'),
            Stub::DOWNLOADS => static fn (Client $c) => $c->database->downloads(),
            Stub::DOWNLOAD => static fn (Client $c) => $c->database->downloadUrl('bogon_ip_v1', 'csvgz'),
        ];
        $bodies = [
            'an HTML page' => ['<html>gateway</html>', 'text/html'],
            'a cut-off body' => ['{"databases":[', 'application/json'],
            'an empty body' => ['', 'application/json'],
            'an array' => ['[]', 'application/json'],
            'a string' => ['"x"', 'application/json'],
            'null' => ['null', 'application/json'],
            'an empty object' => ['{}', 'application/json'],
            'members of the wrong type' => [
                '{"databases":{},"checksums":[],"downloads":"x","id":"x"}', 'application/json',
            ],
            'entries without their members' => [
                '{"databases":[{}],"checksums":{},"downloads":[{}],"id":"x","format":"csvgz"}', 'application/json',
            ],
        ];
        foreach ($calls as $path => $call) {
            foreach ($bodies as $name => [$body, $type]) {
                $stub = new Stub([$path => [
                    'status' => 200,
                    'headers' => ['Content-Type' => $type],
                    'body' => $body,
                ]]);
                try {
                    $call(self::client($stub, retries: 2));
                    self::fail("{$path}, {$name}: returned an answer");
                } catch (InternetDataException $e) {
                    self::assertSame(ErrorKind::ServerError, $e->kind, "{$path}, {$name}");
                    self::assertSame(200, $e->status, "{$path}, {$name}: the status");
                }
                self::assertCount(3, $stub->calls, "{$path}, {$name}: retried like an outage");
            }
        }
    }

    /**
     * The generated deserializer casts a scalar with settype(), so through 2.6.0
     * a version served as "x" came back as 0, an `open` of "yes" as true and a
     * `size` of "760" as [760], each sent once as if it were the answer.
     *
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function wrongTypes(): iterable
    {
        $version = ['id' => 'bogon_ip_v1', 'version' => 1, 'summary' => 'v1', 'formats' => ['csvgz']];
        $family = ['base' => 'bogon_ip', 'name' => 'Bogon IP', 'summary' => 's', 'standing' => 'licensed',
            'open' => false, 'license_type' => 'standard', 'starts' => null, 'expires' => null,
            'renews_at' => null, 'notice_due_at' => null, 'versions' => [$version]];
        $listing = static fn (array $f): array => ['databases' => [$f]];
        $metadata = self::metadata();
        $sums = ['md5' => 'm', 'sha1' => 's1', 'sha256' => 's256', 'sha512' => 's512'];
        $download = self::download();
        yield 'a version of "3"' => [Stub::LIST, $listing(['versions' => [['version' => '3'] + $version]] + $family)];
        yield 'a version of "x"' => [Stub::LIST, $listing(['versions' => [['version' => 'x'] + $version]] + $family)];
        yield 'a version of 1.5' => [Stub::LIST, $listing(['versions' => [['version' => 1.5] + $version]] + $family)];
        yield 'a format of 1' => [Stub::LIST, $listing(['versions' => [['formats' => [1]] + $version]] + $family)];
        // A vocabulary value the spec lacks is read as served from 3.1.0, a wrong type still refused.
        yield 'a sample format of 1' => [Stub::LIST, $listing(['versions' => [['sample_formats' => [1]] + $version]] + $family)];
        yield 'a standing of 1' => [Stub::LIST, $listing(['standing' => 1] + $family)];
        yield 'a license type of 1' => [Stub::LIST, $listing(['license_type' => 1] + $family)];
        yield 'an outcome of 1' => [Stub::DOWNLOADS, ['downloads' => [['outcome' => 1] + $download]]];
        yield 'a checksum format of 1' => [Stub::CHECKSUM, ['id' => 'bogon_ip_v1', 'format' => 1, 'checksums' => $sums]];
        yield 'a version of 1' => [Stub::LIST, $listing(['versions' => [1]] + $family)];
        yield 'an open of "yes"' => [Stub::LIST, $listing(['open' => 'yes'] + $family)];
        yield 'an open of 1' => [Stub::LIST, $listing(['open' => 1] + $family)];
        yield 'an expires of 1' => [Stub::LIST, $listing(['expires' => 1] + $family)];
        yield 'a base of 1' => [Stub::LIST, $listing(['base' => 1] + $family)];
        yield 'entries of "42"' => [Stub::METADATA, ['entries' => '42'] + $metadata];
        yield 'a size of "760"' => [Stub::METADATA, ['size' => ['csvgz' => '760']] + $metadata];
        yield 'a size map of "760"' => [Stub::METADATA, ['size' => '760'] + $metadata];
        yield 'a column name of 1' => [Stub::METADATA, ['schema' => ['csvgz' => [['name' => 1, 'type' => 't']]]] + $metadata];
        yield 'a sample row of 1' => [Stub::METADATA, ['sample' => ['csvgz' => [1]]] + $metadata];
        yield 'an updated of 1' => [Stub::METADATA, ['updated' => 1] + $metadata];
        yield 'a sha256 of 1' => [Stub::CHECKSUM, ['checksums' => ['sha256' => 1] + $sums]];
        yield 'bytes of "10"' => [Stub::DOWNLOADS, ['downloads' => [['bytes' => '10'] + $download]]];
        yield 'a download open of "true"' => [Stub::DOWNLOADS, ['downloads' => [['open' => 'true'] + $download]]];
        yield 'an http_status of "200"' => [Stub::DOWNLOADS, ['downloads' => [['http_status' => '200'] + $download]]];
        // Through 2.7.1 these came back as served.
        yield 'a format of null' => [Stub::LIST, $listing(['versions' => [['formats' => [null]] + $version]] + $family)];
        yield 'a null sample row' => [Stub::METADATA, ['sample' => ['csvgz' => [null]]] + $metadata];
        yield 'a size of null' => [Stub::METADATA, ['size' => ['csvgz' => null]] + $metadata];
        yield 'a null family' => [Stub::LIST, ['databases' => [$family, null]]];
        yield 'a null download' => [Stub::DOWNLOADS, ['downloads' => [null]]];
        // Through 2.7.2 these came back as answers: nothing reads a checksum answer's
        // `id` or `format`, and the deserializer made a date of any string it could.
        $checksum = ['id' => 'bogon_ip_v1', 'format' => 'csvgz', 'checksums' => $sums];
        yield 'a checksum answer without its ID' => [Stub::CHECKSUM, array_diff_key($checksum, ['id' => 0])];
        yield 'a checksum ID of null' => [Stub::CHECKSUM, ['id' => null] + $checksum];
        yield 'a checksum answer without its format' => [Stub::CHECKSUM, array_diff_key($checksum, ['format' => 0])];
        yield 'a checksum format of null' => [Stub::CHECKSUM, ['format' => null] + $checksum];
        yield 'an updated of "x"' => [Stub::METADATA, ['updated' => 'x'] + $metadata];
        yield 'an updated of "tomorrow"' => [Stub::METADATA, ['updated' => 'tomorrow'] + $metadata];
        yield 'an updated on 30 February' => [Stub::METADATA, ['updated' => '2026-02-30'] + $metadata];
        yield 'an updated with a time' => [Stub::METADATA, ['updated' => '2026-09-04T00:00:00Z'] + $metadata];
        yield 'a starts of "x"' => [Stub::LIST, $listing(['starts' => 'x'] + $family)];
        yield 'a starts on 31 November' => [Stub::LIST, $listing(['starts' => '2026-11-31T00:00:00Z'] + $family)];
        yield 'a starts at 24:00' => [Stub::LIST, $listing(['starts' => '2026-09-04T24:00:00Z'] + $family)];
        yield 'a starts with no zone' => [Stub::LIST, $listing(['starts' => '2026-09-04T10:00:00'] + $family)];
        yield 'a created of "now"' => [Stub::DOWNLOADS, ['downloads' => [['created' => 'now'] + $download]]];
        // Through 2.7.4 `$` let a final newline through, and the deserializer read the rest.
        yield 'a starts ending in a newline' => [Stub::LIST, $listing(['starts' => "2026-09-04T10:00:00Z\n"] + $family)];
        yield 'a created ending in a newline' => [Stub::DOWNLOADS,
            ['downloads' => [['created' => "2026-09-04T10:00:00Z\n"] + $download]]];
        yield 'an updated ending in a newline' => [Stub::METADATA, ['updated' => "2026-09-04\n"] + $metadata];
    }

    /** The forms the API sends, a date-time with milliseconds and `Z`, an offset and a full-date, and lowercase. */
    public function testRfc3339DatesAreRead(): void
    {
        $family = ['base' => 'bogon_ip', 'name' => 'Bogon IP', 'summary' => 's', 'standing' => 'licensed',
            'open' => false, 'license_type' => 'standard', 'starts' => '2026-09-04T10:00:00.123Z',
            'expires' => '2027-09-04T10:00:00+05:30', 'renews_at' => '2027-09-04t10:00:00.5z', 'notice_due_at' => null,
            'versions' => [['id' => 'bogon_ip_v1', 'version' => 1, 'summary' => 'v1', 'formats' => ['csvgz']]]];
        $stub = new Stub([
            Stub::LIST => Stub::ok(['databases' => [$family]]),
            Stub::METADATA => Stub::ok(['updated' => '2024-02-29'] + self::metadata()),
        ]);
        $client = self::client($stub);
        $utc = new \DateTimeZone('UTC');

        $listed = $client->database->list()[0];
        self::assertSame('2026-09-04T10:00:00+00:00', $listed->starts?->setTimezone($utc)->format(DATE_ATOM));
        self::assertSame('2027-09-04T04:30:00+00:00', $listed->expires?->setTimezone($utc)->format(DATE_ATOM));
        // RFC 3339 allows a lowercase `t` and `z`, which 2.7.4 refused.
        self::assertSame('2027-09-04T10:00:00+00:00', $listed->renewsAt?->setTimezone($utc)->format(DATE_ATOM));
        self::assertSame('2024-02-29', $client->database->metadata('bogon_ip_v1')->updated->format('Y-m-d'));
        self::assertCount(2, $stub->calls);
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('wrongTypes')]
    public function testAMemberOfTheWrongTypeAtAnyDepthIsARetriedServerError(string $path, array $body): void
    {
        $stub = new Stub([$path => Stub::ok($body)]);
        $client = self::client($stub, retries: 2);
        try {
            match ($path) {
                Stub::LIST => $client->database->list(),
                Stub::METADATA => $client->database->metadata('bogon_ip_v1'),
                Stub::CHECKSUM => $client->database->checksums('bogon_ip_v1', 'csvgz'),
                Stub::DOWNLOADS => $client->database->downloads(),
            };
            self::fail('returned an answer');
        } catch (InternetDataException $e) {
            self::assertSame(ErrorKind::ServerError, $e->kind);
            self::assertSame(200, $e->status);
        }
        self::assertCount(3, $stub->calls, 'retried like an outage');
    }

    /** Refusing these would fail every refused download and every family with no license. */
    public function testNullableAndOptionalMembersStayAnAnswer(): void
    {
        $family = ['base' => 'bogon_ip', 'name' => 'Bogon IP', 'summary' => 's', 'standing' => 'unlicensed',
            'open' => true, 'license_type' => null, 'starts' => null, 'expires' => null,
            'renews_at' => null, 'notice_due_at' => null,
            'versions' => [['id' => 'bogon_ip_v1', 'version' => 1, 'summary' => 'v1', 'formats' => ['csvgz']]]];
        $download = ['bytes' => null, 'http_status' => null, 'apikey_id' => null, 'client_ip' => null,
            'user_agent' => null] + self::download();
        $stub = new Stub([
            Stub::LIST => Stub::ok(['databases' => [$family]]),
            Stub::METADATA => Stub::ok(self::metadata()),
            Stub::DOWNLOADS => Stub::ok(['downloads' => [$download]]),
        ]);
        $client = self::client($stub);

        self::assertNull($client->database->list()[0]->licenseType);
        self::assertSame(42, $client->database->metadata('bogon_ip_v1')->entries);
        self::assertNull($client->database->downloads()[0]->bytes);
        self::assertCount(3, $stub->calls);
    }

    /**
     * The spec requires each of these and lets it be null, so one left out is no answer. Read as null,
     * a key's `expires` said it never expires and a missing `hard_limit` that nothing caps it. A null
     * on a member that may not be null is refused too, one an answer may leave out included.
     */
    public function testAMemberLeftOutThoughItMayBeNullAndANullWhereNoneMayBeAreRetriedServerErrors(): void
    {
        $family = ['base' => 'bogon_ip', 'name' => 'Bogon IP', 'summary' => 's', 'standing' => 'licensed',
            'open' => false, 'license_type' => null, 'starts' => null, 'expires' => null,
            'renews_at' => null, 'notice_due_at' => null,
            'versions' => [['id' => 'bogon_ip_v1', 'version' => 1, 'summary' => 'v1', 'formats' => ['csvgz']]]];
        $download = self::download();
        $entitlement = [
            'org_id' => 'o',
            'apikey' => ['id' => 'k', 'expires' => null, 'allowed_cidrs' => []],
            'plan' => ['key' => 'free', 'name' => 'Free', 'tier' => 'free'],
            'usage' => ['requests' => 1, 'quota' => 2, 'hard_limit' => null,
                'window_start' => '2026-09-04T07:00:00Z', 'window_end' => '2026-10-04T07:00:00Z'],
        ];
        $list = static fn (Client $c): mixed => $c->database->list();
        $downloads = static fn (Client $c): mixed => $c->database->downloads();
        $metadata = static fn (Client $c): mixed => $c->database->metadata('bogon_ip_v1');
        $mine = static fn (Client $c): mixed => $c->myEntitlement();
        $cases = [];
        foreach (['license_type', 'starts', 'expires', 'renews_at', 'notice_due_at'] as $name) {
            $cases["a family without {$name}"] = [
                $list, Stub::LIST, ['databases' => [array_diff_key($family, [$name => 0])]],
            ];
        }
        foreach (['bytes', 'http_status', 'apikey_id', 'client_ip', 'user_agent'] as $name) {
            $cases["a download without {$name}"] = [
                $downloads, Stub::DOWNLOADS, ['downloads' => [array_diff_key($download, [$name => 0])]],
            ];
        }
        $cases['a key without expires'] = [$mine, '/api/v1/entitlement', ['apikey' => [
            'id' => 'k', 'allowed_cidrs' => [],
        ]] + $entitlement];
        $cases['usage without hard_limit'] = [$mine, '/api/v1/entitlement', [
            'usage' => array_diff_key($entitlement['usage'], ['hard_limit' => 0]),
        ] + $entitlement];
        $cases['a null sample_formats'] = [$list, Stub::LIST, ['databases' => [
            ['versions' => [['sample_formats' => null] + $family['versions'][0]]] + $family,
        ]]];
        $cases['a null update_freq'] = [$metadata, Stub::METADATA, ['update_freq' => null] + self::metadata()];
        $cases['a null column description'] = [$metadata, Stub::METADATA, [
            'schema' => ['csvgz' => [['name' => 'n', 'type' => 't', 'description' => null]]],
        ] + self::metadata()];

        // The same answers whole are answers, so a refusal below is the member's doing.
        foreach ([
            [$list, Stub::LIST, ['databases' => [$family]]],
            [$downloads, Stub::DOWNLOADS, ['downloads' => [$download]]],
            [$metadata, Stub::METADATA, self::metadata()],
            [$mine, '/api/v1/entitlement', $entitlement],
        ] as [$call, $path, $body]) {
            $call(self::client(new Stub([$path => Stub::ok($body)]), retries: 0));
        }
        $wrong = [];
        foreach ($cases as $name => [$call, $path, $body]) {
            $stub = new Stub([$path => Stub::ok($body)]);
            try {
                $call(self::client($stub, retries: 1));
                $wrong[] = "{$name}: answered";
            } catch (InternetDataException $e) {
                if ($e->kind !== ErrorKind::ServerError || $e->status !== 200 || count($stub->calls) !== 2) {
                    $wrong[] = "{$name}: {$e->kind->value}, " . count($stub->calls) . ' calls';
                }
            }
        }
        self::assertSame([], $wrong);
    }

    /** @return array<string, mixed> */
    private static function metadata(): array
    {
        return ['id' => 'bogon_ip_v1', 'updated' => '2026-09-04', 'entries' => 42,
            'schema' => ['csvgz' => [['name' => 'range_start', 'type' => 'varchar']]],
            'size' => ['csvgz' => 760]];
    }

    /** @return array<string, mixed> */
    private static function download(): array
    {
        return ['dataset_id' => 'bogon_ip_v1', 'format' => 'csvgz', 'outcome' => 'ok', 'sample' => false,
            'open' => true, 'bytes' => 760, 'http_status' => 200, 'apikey_id' => 'key_1',
            'client_ip' => '203.0.113.7', 'user_agent' => 'curl/8.5.0', 'created' => '2026-09-04T10:00:00Z'];
    }

    public function testATransportFailureIsRetriedAndThenReportedAsNetwork(): void
    {
        $stub = new Stub([Stub::LIST => Stub::transportFailure()]);

        try {
            self::client($stub)->database->list();
            self::fail('a refused connection was not reported');
        } catch (InternetDataException $e) {
            self::assertSame(ErrorKind::Network, $e->kind);
            self::assertTrue($e->isRetryable());
        }
        self::assertCount(3, $stub->calls);
    }

    /**
     * The staleness pin on the public classes: they read the members they name
     * and nothing else, so a member a re-pin adds reaches the generated model
     * while the class a caller holds never hears of it. `renews_at` and
     * `notice_due_at` sat that way until 2.5.0.
     *
     * @return iterable<string, array{class-string, class-string}>
     */
    public static function wireModels(): iterable
    {
        yield 'Database' => [\InternetData\Internal\Model\Database::class, \InternetData\Database::class];
        yield 'DatabaseVersion' => [
            \InternetData\Internal\Model\DatabaseVersion::class,
            \InternetData\DatabaseVersion::class,
        ];
        yield 'DatabaseMetadata' => [
            \InternetData\Internal\Model\DatabaseMetadata::class,
            \InternetData\DatabaseMetadata::class,
        ];
        yield 'DatabaseMetadataColumn' => [
            \InternetData\Internal\Model\DatabaseMetadataColumn::class,
            \InternetData\DatabaseMetadataColumn::class,
        ];
        yield 'Download' => [\InternetData\Internal\Model\Download::class, \InternetData\Download::class];
        yield 'Checksums' => [\InternetData\Internal\Model\DbChecksums::class, \InternetData\Checksums::class];
        $lookups = [
            'AsnHostedDomains' => 'AsnHostedDomains',
            'LookupResponse' => 'Result', 'AsnLookupResponse' => 'AsnResult', 'DomainLookupResponse' => 'DomainResult',
            'ClassDetail' => 'ClassDetail', 'ProxyDetail' => 'ProxyDetail', 'IspproxyDetail' => 'IspproxyDetail',
            'PlaceDetail' => 'PlaceDetail', 'PubproxyDetail' => 'PubproxyDetail',
            'CarrierDetail' => 'CarrierDetail', 'SatelliteDetail' => 'SatelliteDetail', 'SshDetail' => 'SshDetail',
            'SmtpDetail' => 'SmtpDetail', 'WebDetail' => 'WebDetail', 'DnsResolverDetail' => 'DnsResolverDetail',
            'BitTorrentDetail' => 'BitTorrentDetail', 'BotDetail' => 'BotDetail',
            'UserAgentVerdict' => 'UserAgentVerdict', 'Location' => 'Location', 'Asn' => 'Asn', 'Company' => 'Company',
            'AbuseContact' => 'AbuseContact', 'Whois' => 'Whois', 'Rwhois' => 'Rwhois',
            'HostedDomains' => 'HostedDomains', 'AsnPrefix' => 'AsnPrefix', 'DomainDns' => 'DomainDns',
            'DnsAddressRecord' => 'DnsAddressRecord', 'DnsMxRecord' => 'DnsMxRecord', 'DnsNsRecord' => 'DnsNsRecord',
            'DnsCnameRecord' => 'DnsCnameRecord', 'DomainIpRanges' => 'DomainIpRanges',
            'DomainIpRangesDomain' => 'DomainIpRangesDomain',
            'DomainIpRange' => 'DomainIpRange', 'DisposableDetail' => 'DisposableDetail',
            'DomainHost' => 'DomainHost', 'CohostedDomains' => 'CohostedDomains', 'DomainWeb' => 'DomainWeb',
            'DomainWebLinks' => 'DomainWebLinks', 'DomainRedirects' => 'DomainRedirects',
            'DomainBacklinks' => 'DomainBacklinks',
            'ReverseIp' => 'ReverseIp', 'ReverseAsn' => 'ReverseAsn', 'DomainReverseIp' => 'DomainReverseIp',
            'DomainReverseNs' => 'DomainReverseNs', 'DomainReverseMx' => 'DomainReverseMx',
            'DomainCompany' => 'DomainCompany',
            'Entitlement' => 'Entitlement', 'EntitlementApikey' => 'EntitlementApikey',
            'EntitlementPlan' => 'EntitlementPlan', 'EntitlementUsage' => 'EntitlementUsage',
        ];
        foreach ($lookups as $wire => $ours) {
            yield $ours => ["InternetData\\Internal\\Model\\{$wire}", "InternetData\\{$ours}"];
        }
    }

    /**
     * @param class-string $wire
     * @param class-string $ours
     */
    #[DataProvider('wireModels')]
    public function testEveryMemberThePinnedSpecServesIsOnThePublicClass(string $wire, string $ours): void
    {
        $renamed = ['dataset_id' => 'databaseId', 'apikey_id' => 'apiKeyId'];
        $served = array_map(
            static fn (string $member): string => $renamed[$member]
                ?? lcfirst(str_replace('_', '', ucwords($member, '_'))),
            array_keys($wire::openAPITypes()),
        );
        $modeled = array_map(
            static fn (\ReflectionParameter $p): string => $p->getName(),
            (new \ReflectionMethod($ours, '__construct'))->getParameters(),
        );

        self::assertSame([], array_values(array_diff($served, $modeled)), "{$ours} lacks what the spec serves");
    }

    // Every value object is handed out of a mapping the caller does not own, so
    // it must not be writable from underneath whoever else holds it.
    // An Open family's standing stays as served, never derived from `open`;
    // a rolling license's dates come through beside it.
    public function testTheListingCarriesOpenAndTheRenewalDates(): void
    {
        $family = static fn (string $base, string $standing, bool $open, ?string $renews, ?string $notice): array => [
            'base' => $base,
            'name' => $base,
            'summary' => 'one line',
            'standing' => $standing,
            'open' => $open,
            'license_type' => $standing === 'licensed' ? 'standard' : null,
            'starts' => null,
            'expires' => null,
            'renews_at' => $renews,
            'notice_due_at' => $notice,
            'versions' => [['id' => "{$base}_v1", 'version' => 1, 'summary' => 'v1', 'formats' => ['csvgz']]],
        ];
        $stub = new Stub([Stub::LIST => Stub::ok(['databases' => [
            $family('asn', 'unlicensed', true, null, null),
            $family('vpn_ip', 'licensed', false, '2027-01-01T00:00:00Z', '2026-10-02T00:00:00Z'),
        ]])]);

        $got = self::client($stub)->database->list();

        self::assertSame([[true, 'unlicensed'], [false, 'licensed']], [
            [$got[0]->open, $got[0]->standing],
            [$got[1]->open, $got[1]->standing],
        ]);
        self::assertNull($got[0]->renewsAt);
        self::assertNull($got[0]->noticeDueAt);
        self::assertSame('2027-01-01', $got[1]->renewsAt?->format('Y-m-d'));
        self::assertSame('2026-10-02', $got[1]->noticeDueAt?->format('Y-m-d'));
    }

    public function testTheValueObjectsAreReadonly(): void
    {
        $stub = new Stub([Stub::LIST => Stub::ok(['databases' => [[
            'base' => 'bogon_ip',
            'name' => 'Bogon IP',
            'summary' => 'Reserved ranges.',
            'standing' => 'licensed',
            'open' => false,
            'license_type' => 'standard',
            'starts' => null,
            'expires' => null,
            'renews_at' => null,
            'notice_due_at' => null,
            'versions' => [[
                'id' => 'bogon_ip_v1',
                'version' => 1,
                'summary' => 'v1',
                'formats' => ['csvgz', 'mmdb'],
            ]],
        ]]])]);

        $database = self::client($stub)->database->list()[0];

        $this->expectException(Error::class);
        $database->standing = 'unlicensed';
    }

    public function testApiCallsCarryATimeout(): void
    {
        $stub = new Stub(['/api/v2/database/list' => Stub::ok(['databases' => []])]);

        (new Client(new Options(apiKey: 'k', timeout: 7.5, httpClient: $stub->client)))
            ->database->list();

        // Guzzle defaults both to 0, meaning unlimited, so an unset option here
        // is a caller held until the process is killed.
        $this->assertSame(7.5, $stub->options[0][RequestOptions::TIMEOUT]);
        $this->assertSame(7.5, $stub->options[0][RequestOptions::CONNECT_TIMEOUT]);
    }

    public function testATransferIsExemptFromTheWholeRequestTimeout(): void
    {
        $stub = new Stub([
            '/api/v2/database/download' => [
                'status' => 302,
                'headers' => ['Location' => 'https://storage.invalid/bogon_ip_v1.csv.gz'],
            ],
            '/bogon_ip_v1.csv.gz' => ['status' => 200, 'body' => 'payload'],
        ]);

        (new Client(new Options(apiKey: 'k', timeout: 7.5, httpClient: $stub->client)))
            ->database->downloadBytes('bogon_ip_v1', 'csvgz');

        // 7.5s is right for the redirect and wrong for a body that reaches
        // gigabytes, so only the connect phase keeps it.
        $transfer = $stub->options[1];
        $this->assertSame(0, $transfer[RequestOptions::TIMEOUT]);
        $this->assertSame(7.5, $transfer[RequestOptions::CONNECT_TIMEOUT]);
    }

    /**
     * A body stalled after the headers, and one trickled a byte every 20 ms.
     *
     * @return array<string, array{array{stallSeconds?: int, trickleMs?: int}}>
     */
    public static function slowBodies(): array
    {
        return [
            'stalled' => [['stallSeconds' => 5]],
            'trickled' => [['trickleMs' => 20]],
        ];
    }

    // Asserted on a real transport: a stub answers whatever it likes and never
    // reaches a deadline over the body at all. The origin is slower than the
    // bound, so a regression fails the timing assertion instead of hanging.
    /** @param array{stallSeconds?: int, trickleMs?: int} $body */
    #[DataProvider('slowBodies')]
    public function testTheTimeoutBoundsTheWholeBodyNotJustTheHeaders(array $body): void
    {
        $origin = new Origin($body);
        $client = new Client(new Options(apiKey: 'k', baseUrl: $origin->baseUrl, retries: 0, timeout: 0.25));
        $started = microtime(true);
        try {
            $client->database->list();
            $this->fail('a slow body was not cut off');
        } catch (InternetDataException $e) {
            $this->assertSame(ErrorKind::Network, $e->kind);
            $this->assertTrue($e->isRetryable(), 'a timeout is worth another attempt');
        } finally {
            $elapsed = microtime(true) - $started;
            $origin->stop();
        }

        $this->assertGreaterThanOrEqual(0.2, $elapsed, 'failed without waiting');
        $this->assertLessThan(1.5, $elapsed, 'waited past its 0.25s bound');
    }

    public function testANegativeTimeoutIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Options(timeout: -1);
    }

    /**
     * Guzzle refused these only once a request was built, so the client and the
     * call both took them and every call then failed, having sent nothing
     * (2.2.1, measured 2026-09-25). Refused where set.
     */
    public function testATimeoutNoAttemptCanMeetIsRefusedWhereItIsSet(): void
    {
        $stub = new Stub(['/.well-known/oauth-authorization-server' => Stub::ok([
            'issuer' => Client::DEFAULT_BASE_URL,
            'authorization_endpoint' => Client::DEFAULT_BASE_URL . '/oauth/authorize',
            'token_endpoint' => Client::DEFAULT_BASE_URL . '/oauth/token',
        ])]);
        $client = self::client($stub);
        foreach ([NAN, INF, 0.0005, 9e15, 1e300] as $bad) {
            foreach (['client' => fn () => new Options(timeout: $bad),
                'call' => fn () => $client->oauth->metadata(['timeout' => $bad])] as $where => $set) {
                try {
                    $set();
                    self::fail("{$where} took timeout {$bad}");
                } catch (InvalidArgumentException $e) {
                    self::assertStringContainsString('timeout', $e->getMessage());
                }
            }
        }
        self::assertCount(0, $stub->calls, 'and not one request was spent finding out');

        foreach ([0, 0.001, 8.9e15] as $good) {
            new Options(timeout: $good);
            $issuer = $client->oauth->metadata(['timeout' => $good])->issuer;
            self::assertSame(Client::DEFAULT_BASE_URL, $issuer, "timeout {$good}");
        }
    }

    private static function client(Stub $stub, int $retries = 2): Client
    {
        return new Client(new Options(apiKey: 'secret-key', retries: $retries, httpClient: $stub->client));
    }
}
