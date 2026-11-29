<?php

declare(strict_types=1);

namespace InternetData\Tests;

use InternetData\Cache;
use InternetData\CapReachedException;
use InternetData\Client;
use InternetData\Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * A capped answer ends with a new day or a raised cap, so it is cached for a
 * minute at most, in memory and in a store, rather than for the client's TTL,
 * and every hit on it raises again.
 */
final class CacheLifeTest extends TestCase
{
    private const FLAGS = [
        '45.83.91.1' => [],
        '45.83.91.2' => ['cap_reached' => false],
        '45.83.91.3' => ['cap_reached' => true],
    ];

    /** One call of either kind, a capped answer's raise swallowed: what is cached is the question. */
    private static function call(Client $client, string $how, string $ip): void
    {
        try {
            $how === 'lookup' ? $client->lookup($ip) : $client->lookupBatch([$ip, '45.83.91.1']);
        } catch (CapReachedException) {
        }
    }

    private static function stub(): Stub
    {
        $routes = [];
        foreach (self::FLAGS as $ip => $flags) {
            $routes[$ip] = Stub::ok(Stub::answer($ip, $flags));
        }
        return new Stub(Stub::lookups($routes));
    }

    /** @return list<array{string, string, int, int}> */
    public static function cases(): array
    {
        $cases = [];
        foreach (['lookup', 'lookupBatch'] as $how) {
            foreach ([
                ['45.83.91.1', 3600, 3600],
                ['45.83.91.2', 3600, 3600],
                ['45.83.91.3', 3600, 60],
                ['45.83.91.3', 5, 5],
                ['45.83.91.1', 5, 5],
            ] as [$ip, $ttl, $want]) {
                $cases["$how $ip under $ttl s"] = [$how, $ip, $ttl, $want];
            }
        }
        return $cases;
    }

    #[DataProvider('cases')]
    public function testEachAnswerIsCachedAsLongAsItsFlagsAllow(string $how, string $ip, int $ttl, int $want): void
    {
        $client = new Client(new Options(cacheTtlSeconds: $ttl, httpClient: self::stub()->client));

        $before = microtime(true);
        self::call($client, $how, $ip);
        $after = microtime(true);

        $cache = (new ReflectionProperty(Client::class, 'cache'))->getValue($client);
        self::assertInstanceOf(Cache::class, $cache);
        $expires = $cache->expiry($ip);
        self::assertNotNull($expires);
        self::assertGreaterThanOrEqual($before + $want, $expires);
        self::assertLessThanOrEqual($after + $want, $expires);
    }

    #[DataProvider('cases')]
    public function testEachAnswerIsStoredAsLongAsItsFlagsAllow(string $how, string $ip, int $ttl, int $want): void
    {
        $store = new ArrayStore();
        $client = new Client(new Options(cacheTtlSeconds: $ttl, cacheStore: $store, httpClient: self::stub()->client));

        self::call($client, $how, $ip);

        $ttls = $store->ttls;
        sort($ttls);
        $expected = $how === 'lookup' ? [$want] : array_values(array_unique([$want, $ttl]));
        sort($expected);
        self::assertSame($expected, $ttls);
    }

    public function testAReducedAnswerIsStillCachedSoARepeatSendsNothingAndRaisesAgain(): void
    {
        $stub = self::stub();
        $client = new Client(new Options(httpClient: $stub->client));

        $raised = [];
        for ($i = 0; $i < 3; $i++) {
            try {
                $client->lookup('45.83.91.3');
                self::fail("call {$i} returned an answer");
            } catch (CapReachedException $e) {
                $raised[] = $e->result->capReached;
            }
        }

        self::assertSame([true, true, true], $raised);
        self::assertCount(1, $stub->calls);
    }
}
