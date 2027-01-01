<?php

declare(strict_types=1);

namespace InternetData\Tests;

use InternetData\Cache;
use InternetData\Client;
use InternetData\Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/** Retired flags on a successful answer do not change its lifetime. */
final class CacheLifeTest extends TestCase
{
    private const FLAGS = [
        '45.83.91.1' => [],
        '45.83.91.2' => ['cap_reached' => false],
        '45.83.91.3' => ['cap_reached' => true],
    ];

    private static function call(Client $client, string $how, string $ip): void
    {
        $answer = $how === 'lookup' ? $client->lookup($ip) : $client->lookupBatch([$ip, '45.83.91.1'])[$ip];
        self::assertInstanceOf(\InternetData\Result::class, $answer);
        self::assertSame($ip, $answer->ip);
    }

    private static function stub(): Stub
    {
        $routes = [];
        foreach (self::FLAGS as $ip => $flags) {
            $routes[$ip] = Stub::ok(Stub::answer($ip, $flags));
        }
        return new Stub(Stub::lookups($routes));
    }

    /** @return array<string, array{string, string, int}> */
    public static function cases(): array
    {
        $cases = [];
        foreach (['lookup', 'lookupBatch'] as $how) {
            foreach (array_keys(self::FLAGS) as $ip) {
                foreach ([5, 3600] as $ttl) {
                    $cases["$how $ip under $ttl s"] = [$how, $ip, $ttl];
                }
            }
        }
        return $cases;
    }

    #[DataProvider('cases')]
    public function testEachAnswerIsCachedForTheConfiguredTime(string $how, string $ip, int $ttl): void
    {
        $client = new Client(new Options(cacheTtlSeconds: $ttl, httpClient: self::stub()->client));

        $before = microtime(true);
        self::call($client, $how, $ip);
        $after = microtime(true);

        $cache = (new ReflectionProperty(Client::class, 'cache'))->getValue($client);
        self::assertInstanceOf(Cache::class, $cache);
        $expires = $cache->expiry($ip);
        self::assertNotNull($expires);
        self::assertGreaterThanOrEqual($before + $ttl, $expires);
        self::assertLessThanOrEqual($after + $ttl, $expires);
    }

    #[DataProvider('cases')]
    public function testEachAnswerIsStoredForTheConfiguredTime(string $how, string $ip, int $ttl): void
    {
        $store = new ArrayStore();
        $client = new Client(new Options(cacheTtlSeconds: $ttl, cacheStore: $store, httpClient: self::stub()->client));

        self::call($client, $how, $ip);

        self::assertSame([$ttl], $store->ttls);
    }

    public function testARepeatReadsAnAnswerWithTheRetiredFlagFromCache(): void
    {
        $stub = self::stub();
        $client = new Client(new Options(httpClient: $stub->client));

        for ($i = 0; $i < 3; $i++) {
            $result = $client->lookup('45.83.91.3');
            self::assertSame('45.83.91.3', $result->ip);
            self::assertTrue($result->raw['cap_reached']);
            self::assertFalse(property_exists($result, 'capReached'));
        }

        self::assertCount(1, $stub->calls);
    }
}
