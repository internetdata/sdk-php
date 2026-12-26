<?php

declare(strict_types=1);

namespace InternetData\Tests;

use InternetData\Client;
use InternetData\ErrorKind;
use InternetData\InternetDataException;
use InternetData\Options;
use PHPUnit\Framework\TestCase;

/** The corpus's `retryAfter`, `unreadable` and `notAddresses`, asked through the client. */
final class CorpusRefusalsTest extends TestCase
{
    private const IP = '146.70.116.130';

    /** @var array<string, mixed> */
    private static array $data;

    public static function setUpBeforeClass(): void
    {
        self::$data = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    public function testARetryAfterIsDigitsOrAnHttpDateAndNothingElse(): void
    {
        $section = self::$data['retryAfter'];
        self::assertNotEmpty($section['cases']);
        $wrong = [];
        foreach ($section['cases'] as $case) {
            $stub = new Stub(['/' . self::IP => [
                'status' => $section['status'],
                'headers' => ['Retry-After' => $case['value']],
                'body' => $section['body'],
            ]]);
            $e = self::refusal(new Client(new Options(httpClient: $stub->client, retries: 1)), self::IP);
            // `wait` asks for no time at all, and `backoff` for more than a client can sleep:
            // both are retried on the client's own backoff, which is what `[0, 250]` is.
            $want = $case['expect'] === 'quota' ? ['quota_exceeded', [0]] : ['rate_limited', [0, 250]];
            $got = [$e?->kind->value, $stub->delays];
            if ($got !== $want) {
                $wrong[] = "{$case['value']}: " . json_encode($got) . ', want ' . json_encode($want);
            }
        }
        self::assertSame([], $wrong);
    }

    public function testABodyThatIsNotTheAnswerIsARetriedServerError(): void
    {
        $section = self::$data['unreadable'];
        $expect = $section['expect'];
        $serve = static function (string $text) use ($section): array {
            $stub = new Stub(['/' . self::IP => ['status' => $section['status'], 'body' => $text]]);
            return [$stub, new Client(new Options(httpClient: $stub->client, retries: 1, cache: false))];
        };
        self::assertNotEmpty($section['controls']);
        foreach ($section['controls'] as $control) {
            [, $client] = $serve($control['text']);
            self::assertSame(self::IP, $client->lookup(self::IP)->ip, "control {$control['name']}");
        }
        self::assertNotEmpty($section['cases']);
        $wrong = [];
        foreach ($section['cases'] as $case) {
            [$stub, $client] = $serve($case['text']);
            $e = self::refusal($client, self::IP);
            $got = [$e?->kind->value, $e?->isRetryable(), $e?->status, count($stub->calls)];
            if ($got !== [$expect['kind'], $expect['retryable'], $section['status'], 2]) {
                $wrong[] = "{$case['name']}: " . json_encode($got);
            }
        }
        self::assertSame([], $wrong);
    }

    public function testTextThatIsNoAddressIsRefusedWithNothingSentAndNeverRepeated(): void
    {
        $section = self::$data['notAddresses'];
        $expect = $section['expect'];
        self::assertNotEmpty($section['texts']);
        $message = $expect['messageStarts'] . 'lookupAsn, and a domain with lookupDomain';
        $wrong = [];
        foreach ([...$section['texts'], "8.8.8.8\0", "::1\n", 'fe80::1%', 'myip%eth0'] as $text) {
            $stub = new Stub();
            $client = new Client(new Options(httpClient: $stub->client, retries: 0));
            foreach ([[], ['userAgent' => 'Googlebot/2.1']] as $options) {
                $e = self::refusal($client, $text, $options);
                $got = [$e?->kind->value, $e?->isRetryable(), $e?->status, $e?->getMessage()];
                if ($got !== [$expect['kind'], $expect['retryable'], null, $message]) {
                    $wrong[] = json_encode($text) . ': ' . json_encode($got);
                }
            }
            if (count($stub->calls) !== $expect['requests']) {
                $wrong[] = 'sent ' . json_encode($text);
            }
        }
        self::assertSame([], $wrong);
    }

    /** @param array<string, mixed> $options */
    private static function refusal(Client $client, string $ip, array $options = []): ?InternetDataException
    {
        try {
            $client->lookup($ip, $options);
        } catch (InternetDataException $e) {
            return $e;
        }
        return null;
    }
}
