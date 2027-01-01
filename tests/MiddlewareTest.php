<?php

declare(strict_types=1);

namespace InternetData\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use InternetData\CapReachedException;
use InternetData\Client;
use InternetData\ErrorKind;
use InternetData\InternetDataException;
use InternetData\Middleware\Condition;
use InternetData\Middleware\Core;
use InternetData\Middleware\Lookup;
use InternetData\Middleware\Options as MwOptions;
use InternetData\Middleware\RequestView;
use InternetData\Middleware\Selectors;
use InternetData\Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * The middleware half of the shared conformance corpus, plus the PHP-specific parts.
 *
 * This SDK is camelCase throughout, so a condition written here says `isVpn` and
 * `rpkiStatus` while the corpus says `is_vpn` and `rpki_status`. The rename is a
 * general snake-to-camel rather than a lookup table, which is why a nested member,
 * and a path such as `asn.rpki_status`, needs no entry of its own.
 */
final class MiddlewareTest extends TestCase
{
    private const PUBLIC_IP = '146.70.116.130';

    /** @return array<string, mixed> */
    private static function corpus(): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        return $data;
    }

    /**
     * A served answer from the corpus's lookup cases, decoded with objects so a detail
     * served as `{}` is not sent as `[]`.
     */
    private static function answer(string $name): object
    {
        $data = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            false,
            512,
            JSON_THROW_ON_ERROR
        );
        foreach ($data->lookup as $case) {
            if ($case->name === $name) {
                return $case->body;
            }
        }
        self::fail("the corpus has no lookup case {$name}");
    }

    /** The corpus's `middleware.capped` body, decoded with objects so a detail served as `{}` stays one. */
    private static function cappedBody(): object
    {
        $data = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            false,
            512,
            JSON_THROW_ON_ERROR
        );
        return $data->middleware->capped->body;
    }

    /** Turn the corpus's wire names into this SDK's idiom, at every depth. */
    private static function toIdiom(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map([self::class, 'toIdiom'], $value);
        }
        $out = [];
        foreach ($value as $key => $entry) {
            $out[self::camel((string) $key)] = self::toIdiom($entry);
        }
        return $out;
    }

    private static function camel(string $name): string
    {
        return lcfirst(str_replace('_', '', ucwords($name, '_')));
    }

    private static function serving(object|array $body, int $status = 200): Stub
    {
        $ip = is_object($body) ? $body->ip : ($body['ip'] ?? self::PUBLIC_IP);
        return new Stub(Stub::lookups([$ip => ['status' => $status, 'body' => $body]]));
    }

    private static function client(Stub $stub): Client
    {
        return new Client(new Options(cache: false, retries: 0, httpClient: $stub->client));
    }

    private static function selectors(): Selectors
    {
        return new Selectors(fn (Req $request): RequestView => new RequestView(
            header: fn (string $name): ?string => $request->headers[strtolower($name)] ?? null,
            frameworkIp: fn (): ?string => $request->ip,
        ));
    }

    private static function core(MwOptions $options): Core
    {
        return new Core($options, self::selectors()->default());
    }

    public function testAConditionCanStillMatchASeenDayByDate(): void
    {
        $result = self::client(self::serving(Stub::answer(self::PUBLIC_IP, [
            'is_vpn' => true,
            'vpn' => ['last_seen' => '2026-10-19'],
        ])))->lookup(self::PUBLIC_IP);

        self::assertInstanceOf(\DateTimeImmutable::class, $result->vpn->lastSeen);
        self::assertTrue(Condition::matches(['vpn' => ['lastSeen' => '2026-10-19']], $result));
        self::assertFalse(Condition::matches(['vpn' => ['lastSeen' => '2026-10-20']], $result));
        self::assertSame(['vpn.lastSeen.day'], Condition::missingMembers([
            'vpn' => ['lastSeen' => ['day' => '2026-10-19']],
        ], $result));
    }

    public function testAnEntryOfAnAnyOfListThatNamesNothingIsIgnored(): void
    {
        $result = self::client(self::serving(Stub::answer(self::PUBLIC_IP, [
            'is_vpn' => false,
            'vpn' => ['provider' => 'nordvpn'],
        ])))->lookup(self::PUBLIC_IP);

        self::assertFalse(Condition::matches(['isVpn' => [true, false]], $result));
        self::assertFalse(Condition::matches(['isHosting' => [true, null]], $result), 'an absent member');
        self::assertFalse(Condition::matches(['vpn' => [['provider' => false], ['provider' => 'zzz']]], $result));
        self::assertFalse(Condition::matches(['vpn' => ['provider' => [null, 'zzz']]], $result));
        self::assertTrue(Condition::matches(['vpn' => ['provider' => [false, 'nordvpn']]], $result));
    }

    /** @return array<string, array{0: array<mixed>}> */
    public static function entriesThatAreNoCondition(): array
    {
        return [
            'a flag named with no value' => [['isVpn']],
            'a bare true' => [[true]],
            'a name beside a condition' => [[['isVpn' => true], 'isTor']],
            'a true beside a condition' => [[['isTor' => true], true]],
            'a list in a list' => [[[['isVpn' => true]]]],
        ];
    }

    /** @param array<mixed> $condition */
    #[DataProvider('entriesThatAreNoCondition')]
    public function testAnEntryOfTheListThatIsNoConditionIsRefusedWhenBuilt(array $condition): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('each entry of a list of block conditions must be a condition');
        self::core(new MwOptions(blockCondition: $condition));
    }

    public function testATimeoutOrRetryCountOfNullIsTheDefault(): void
    {
        $options = new MwOptions(apiKey: 'k', timeout: null, retries: null);

        self::assertSame([2.5, 0], [$options->timeout, $options->retries]);
        self::assertSame(2.5, json_decode((string) json_encode($options), true)['timeout']);
        self::core($options);
        $set = new MwOptions(timeout: 1.5, retries: 3);
        self::assertSame([1.5, 3], [$set->timeout, $set->retries]);
    }

    public function testCorpusConditions(): void
    {
        $wire = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            false,
            512,
            JSON_THROW_ON_ERROR
        )->middleware->conditions;
        foreach (self::corpus()['middleware']['conditions'] as $i => $case) {
            $why = "{$case['name']}: {$case['why']}";
            $result = isset($case['bogon'])
                ? (new Client(new Options()))->lookup($case['bogon'])
                : self::client(self::serving($wire[$i]->body))->lookup($case['body']['ip']);

            /** @var array<mixed> $condition */
            $condition = self::toIdiom($case['condition']);
            self::assertSame(
                $case['expect']['blocked'],
                Condition::matches($condition, $result),
                $why
            );

            $missing = Condition::missingMembers($condition, $result);
            sort($missing);
            $want = array_map([self::class, 'camel'], $case['expect']['missing']);
            sort($want);
            self::assertSame($want, $missing, $why);
        }
    }

    public function testCorpusRefusesAConditionThatConstrainsNothing(): void
    {
        foreach (self::corpus()['middleware']['invalidConditions'] as $case) {
            $refused = false;
            try {
                self::core(new MwOptions(blockCondition: self::toIdiom($case['condition'])));
            } catch (\InvalidArgumentException $e) {
                $refused = str_contains($e->getMessage(), 'constrains nothing');
            }
            self::assertTrue($refused, "{$case['name']}: {$case['why']}");
        }
    }

    /** @return array<string, array{0: array<mixed>, 1: string}> A condition, and the path its refusal names. */
    public static function unusableBounds(): array
    {
        $nan = ['asn' => ['asn' => ['gte' => NAN]]];
        return [
            'gte NaN' => [$nan, 'blockCondition.asn.asn.gte must be a number, got NAN'],
            'gt NaN' => [['asn' => ['asn' => ['gt' => NAN]]], 'blockCondition.asn.asn.gt must be a number, got NAN'],
            'lte NaN' => [['asn' => ['asn' => ['lte' => NAN]]], 'blockCondition.asn.asn.lte must be a number, got NAN'],
            'lt NaN' => [['asn' => ['asn' => ['lt' => NAN]]], 'blockCondition.asn.asn.lt must be a number, got NAN'],
            'NaN beside a number' => [
                ['asn' => ['asn' => ['gte' => 1, 'lt' => NAN]]],
                'blockCondition.asn.asn.lt must be a number, got NAN',
            ],
            'a string limit' => [
                ['asn' => ['asn' => ['gte' => '5']]],
                'blockCondition.asn.asn.gte must be a number, got string',
            ],
            'a list limit' => [
                ['asn' => ['asn' => ['lte' => [1]]]],
                'blockCondition.asn.asn.lte must be a number, got array',
            ],
            'a bool limit' => [
                ['asn' => ['asn' => ['gt' => true]]],
                'blockCondition.asn.asn.gt must be a number, got bool',
            ],
            'an object limit' => [
                ['asn' => ['asn' => ['lt' => new \stdClass()]]],
                'blockCondition.asn.asn.lt must be a number, got stdClass',
            ],
            'a bound with no limit' => [
                ['asn' => ['asn' => ['gte' => null]]],
                'blockCondition.asn.asn is a bound with no limit',
            ],
            'a bound with only unset limits' => [
                ['resproxy' => ['hits' => ['gte' => null, 'lt' => null]], 'isResproxy' => true],
                'blockCondition.resproxy.hits is a bound with no limit',
            ],
            'NaN among any-of bounds' => [
                ['asn' => ['asn' => [['lt' => 5], ['gte' => NAN]]]],
                'blockCondition.asn.asn.gte must be a number, got NAN',
            ],
            'NaN in the second of a list of conditions' => [
                [['isVpn' => true], ['asn' => ['asn' => ['gte' => NAN]]]],
                'blockCondition.asn.asn.gte must be a number, got NAN',
            ],
        ];
    }

    /** @param array<mixed> $condition */
    #[DataProvider('unusableBounds')]
    public function testABoundNoAnswerCanBeComparedWithIsRefusedWhenBuilt(array $condition, string $refusal): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($refusal);
        self::core(new MwOptions(blockCondition: $condition));
    }

    public function testABoundWithRealLimitsStillBuildsAndBlocksByTheAnswer(): void
    {
        $answer = fn (): Client => self::client(self::serving(self::answer('free-answer')));
        $blocks = static fn (array $condition, Client $client): ?bool => self::core(new MwOptions(
            client: $client,
            blockCondition: $condition,
        ))->evaluate(new Req())?->blocked;

        self::assertTrue($blocks(['asn' => ['asn' => ['gte' => 9009]]], $answer()));
        self::assertTrue($blocks(['asn' => ['asn' => ['gte' => 1.5, 'lt' => 10000]]], $answer()));
        self::assertTrue($blocks(['asn' => ['asn' => ['gte' => null, 'lte' => 9009]]], $answer()), 'a null limit is unset');
        self::assertTrue($blocks(['asn' => ['asn' => ['lt' => INF]]], $answer()));
        self::assertFalse($blocks(['asn' => ['asn' => ['gt' => 9009]]], $answer()));
        self::assertFalse($blocks(['asn' => ['asn' => ['gte' => INF]]], $answer()));
        self::assertFalse($blocks(['asn' => ['asn' => [['gte' => 9010], ['lt' => 9009]]]], $answer()));
    }

    public function testEnrichesWithoutBlockingWhenNoConditionIsConfigured(): void
    {
        $stub = self::serving(self::answer('free-answer'));
        $core = self::core(new MwOptions(client: self::client($stub)));
        $lookup = $core->evaluate(new Req());
        self::assertNotNull($lookup);
        self::assertFalse($lookup->blocked);
        self::assertSame('AT', $lookup->result?->location->country);
        self::assertSame(9009, $lookup->result?->asn->asn);
        self::assertSame(self::PUBLIC_IP, $lookup->ip);
    }

    public function testACountryConditionBlocksWithoutAKeyAndAnotherCountryPasses(): void
    {
        $blocking = self::core(new MwOptions(
            client: self::client(self::serving(self::answer('free-answer'))),
            blockCondition: ['location' => ['country' => ['DE', 'AT']]],
        ));
        self::assertTrue($blocking->evaluate(new Req())?->blocked);

        $passing = self::core(new MwOptions(
            client: self::client(self::serving(self::answer('free-answer'))),
            blockCondition: ['location' => ['country' => 'DE']],
        ));
        self::assertFalse($passing->evaluate(new Req())?->blocked);
    }

    // A bot is a paid answer's: a condition on `isBot` is judged on a paid answer, and the
    // `bot` row reaches a condition by its members.
    public function testABotConditionBlocksABotsAddressAndPassesAnother(): void
    {
        $bot = self::answer('paid-bot');
        $core = fn (object $body, array $condition): Core => self::core(new MwOptions(
            client: self::client(self::serving($body)),
            blockCondition: $condition,
            onMissingField: 'throw',
        ));
        $visitor = fn (object $body): Req => new Req(ip: $body->ip);

        self::assertTrue($core($bot, ['isBot' => true])->evaluate($visitor($bot))?->blocked);
        self::assertTrue($core($bot, ['bot' => ['verified' => true]])->evaluate($visitor($bot))?->blocked);
        $free = self::answer('free-answer');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/isBot, which your plan does not include/');
        $core($free, ['isBot' => true])->evaluate($visitor($free));
    }

    // An ISP proxy is a paid answer's, like a datacenter proxy: a condition on `isIspproxy` matches a
    // served true, the row reaches a condition by its members, a served false passes, and a free
    // answer, which lacks both members, is a plan gap that never matches.
    public function testAnIspProxyConditionBlocksAServedTrueAndReportsAPlanGapOnAFreeBody(): void
    {
        $paid = self::answer('paid-every-detail');
        $notProxy = self::answer('paid-full-shape');
        $free = self::answer('free-answer');
        $run = function (object $body, array $condition, array &$warnings): ?bool {
            $core = self::core(new MwOptions(
                client: self::client(self::serving($body)),
                blockCondition: $condition,
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            return $core->evaluate(new Req(ip: $body->ip))?->blocked;
        };

        foreach ([['isIspproxy' => true], ['ispproxy' => ['confidence' => 'medium']]] as $condition) {
            $warnings = [];
            self::assertTrue($run($paid, $condition, $warnings), json_encode($condition));
            self::assertSame([], $warnings, 'a served ISP proxy is no plan gap');
        }
        $warnings = [];
        self::assertFalse($run($notProxy, ['isIspproxy' => true], $warnings));
        self::assertSame([], $warnings, 'a served false is no plan gap');

        $warnings = [];
        self::assertFalse($run($free, ['isIspproxy' => true], $warnings));
        self::assertCount(1, $warnings);
        self::assertStringContainsString('blockCondition names isIspproxy,', $warnings[0]);
    }

    // IP Place is a paid answer's: a condition on `isPlace` or on `place.category` matches a served
    // place from a public peer, a served false passes, a place with no point is no plan gap for a
    // condition on its category, and a free answer, which lacks both members, is a plan gap.
    public function testAPlaceConditionBlocksAServedPlaceAndReportsAPlanGapOnAFreeBody(): void
    {
        $paid = self::answer('paid-every-detail');
        $noPoint = clone $paid;
        $noPoint->place = (object) [...(array) $paid->place, 'latitude' => null, 'longitude' => null];
        $notPlace = self::answer('paid-full-shape');
        $free = self::answer('free-answer');
        $run = function (object $body, array $condition, array &$warnings): ?bool {
            $core = self::core(new MwOptions(
                client: self::client(self::serving($body)),
                blockCondition: $condition,
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            return $core->evaluate(new Req(ip: $body->ip))?->blocked;
        };

        $conditions = [['isPlace' => true], ['place' => ['category' => 'airport']], ['place' => ['iata' => ['LHR', 'JFK']]]];
        foreach ([$paid, $noPoint] as $body) {
            foreach ($conditions as $condition) {
                $warnings = [];
                self::assertTrue($run($body, $condition, $warnings), json_encode($condition));
                self::assertSame([], $warnings, 'a served place is no plan gap');
            }
        }
        $warnings = [];
        self::assertFalse($run($paid, ['place' => ['category' => 'hotel']], $warnings), 'another category passes');
        self::assertSame([], $warnings);
        $warnings = [];
        self::assertFalse($run($notPlace, ['isPlace' => true], $warnings));
        self::assertSame([], $warnings, 'a served false is no plan gap');
        $warnings = [];
        self::assertFalse($run($notPlace, ['place' => ['category' => 'airport']], $warnings));
        self::assertSame([], $warnings, 'an empty place is no plan gap');

        $warnings = [];
        self::assertFalse($run($free, ['isPlace' => true], $warnings));
        self::assertCount(1, $warnings);
        self::assertStringContainsString('blockCondition names isPlace,', $warnings[0]);
    }

    // The free plan's answer leaves out the eight flags, which read null, so a condition on one is a
    // plan gap; the same flag served false on a paid answer is no gap.
    public function testAFlagTheAnswerLeavesOutIsReportedAsAPlanGap(): void
    {
        $flags = [
            'isBot', 'isCarrier', 'isSatellite', 'isSsh', 'isSmtp', 'isWeb', 'isDnsResolver', 'isBittorrent',
        ];
        $free = self::answer('free-answer');
        $paid = self::answer('paid-full-shape');
        foreach ($flags as $flag) {
            $warnings = [];
            $core = self::core(new MwOptions(
                client: self::client(self::serving($free)),
                blockCondition: [$flag => true],
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            $lookup = $core->evaluate(new Req(ip: $free->ip));
            self::assertNull($lookup?->result?->{$flag}, "{$flag} reads null");
            self::assertFalse($lookup->blocked, $flag);
            self::assertCount(1, $warnings, $flag);
            self::assertStringContainsString("blockCondition names {$flag},", $warnings[0]);

            $warnings = [];
            $core = self::core(new MwOptions(
                client: self::client(self::serving($paid)),
                blockCondition: [$flag => true],
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            $core->evaluate(new Req(ip: $paid->ip));
            self::assertSame([], $warnings, "{$flag} is served on a paid answer, even as false");
        }
    }

    // The free plan's answer leaves out the AS's `type`, which reads null: a condition on it is a plan
    // gap and never matches, and the same condition on a paid answer that serves it is no gap.
    public function testAnAsnTypeTheAnswerLeavesOutIsReportedAsAPlanGapAndNeverMatches(): void
    {
        $free = self::answer('free-answer');
        $paid = self::answer('paid-full-shape');
        $condition = ['asn' => ['type' => ['hosting', 'business']]];

        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client(self::serving($free)),
            blockCondition: $condition,
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        $lookup = $core->evaluate(new Req(ip: $free->ip));
        self::assertNull($lookup?->result?->asn->type);
        self::assertFalse($lookup->blocked);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('blockCondition names asn.type,', $warnings[0]);

        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client(self::serving($paid)),
            blockCondition: $condition,
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        $lookup = $core->evaluate(new Req(ip: $paid->ip));
        self::assertSame('hosting', $lookup?->result?->asn->type);
        self::assertTrue($lookup->blocked);
        self::assertSame([], $warnings);
    }

    // The free plan's answer leaves out `company` and `abuse`, which read null: a term inside either
    // is a plan gap reported by the OBJECT's name and never matches, and the same term on a paid
    // answer that carries them is no gap.
    public function testACompanyOrAbuseTheAnswerLeavesOutIsReportedByItsNameAndNeverMatches(): void
    {
        $free = self::answer('free-answer');
        $paid = self::answer('paid-full-shape');
        $conditions = [
            'company' => ['company' => ['type' => 'hosting']],
            'company name' => ['company' => ['name' => 'M247 LTD Vienna Infrastructure']],
            'abuse' => ['abuse' => ['email' => 'abuse@m247.ro']],
        ];
        foreach ($conditions as $label => $condition) {
            $object = (string) array_key_first($condition);
            $warnings = [];
            $core = self::core(new MwOptions(
                client: self::client(self::serving($free)),
                blockCondition: $condition,
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            $lookup = $core->evaluate(new Req(ip: $free->ip));
            self::assertNotNull($lookup?->result, $label);
            self::assertFalse($lookup->blocked, $label);
            self::assertNull($lookup->result->{$object}, $label);
            self::assertSame([$object], Condition::missingMembers($condition, $lookup->result), $label);
            self::assertCount(1, $warnings, $label);
            self::assertStringContainsString("blockCondition names {$object},", $warnings[0]);

            $warnings = [];
            $core = self::core(new MwOptions(
                client: self::client(self::serving($paid)),
                blockCondition: $condition,
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            $lookup = $core->evaluate(new Req(ip: $paid->ip));
            self::assertTrue($lookup?->blocked, "{$label}: served on a paid answer, it matches");
            self::assertSame([], $warnings, $label);
        }

        $strict = self::core(new MwOptions(
            client: self::client(self::serving($free)),
            blockCondition: ['company' => ['type' => 'hosting']],
            onMissingField: 'throw',
        ));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/company, which your plan does not include/');
        $strict->evaluate(new Req(ip: $free->ip));
    }

    public function testSkipClaimsTheRequest(): void
    {
        $stub = self::serving(self::answer('paid-full-shape'));
        $core = self::core(new MwOptions(
            client: self::client($stub),
            skip: fn (Req $r): bool => true,
        ));
        self::assertNull($core->evaluate(new Req()));
        self::assertSame([], $stub->calls);
    }

    public function testFailsOpenOnALookupErrorAndClosedOnlyWhenAsked(): void
    {
        $failing = self::client(self::serving(['ip' => self::PUBLIC_IP, 'error' => 'boom'], 500));
        $open = self::core(new MwOptions(
            client: $failing,
            blockCondition: ['location' => ['country' => 'AT']],
        ));
        $lookup = $open->evaluate(new Req());
        self::assertNotNull($lookup);
        self::assertFalse($lookup->blocked);
        self::assertInstanceOf(InternetDataException::class, $lookup->error);
        self::assertNull($lookup->result);

        $closed = self::core(new MwOptions(
            client: $failing,
            blockCondition: ['location' => ['country' => 'AT']],
            failClosed: true,
        ));
        self::assertTrue($closed->evaluate(new Req())?->blocked);
    }

    public function testARateLimitStillFailsOpen(): void
    {
        $limited = self::client(new Stub(Stub::lookups([self::PUBLIC_IP => [
            'status' => 429,
            'headers' => ['Retry-After' => '30'],
            'body' => ['error' => 'rate limit exceeded'],
        ]])));
        $core = self::core(new MwOptions(
            client: $limited,
            blockCondition: ['location' => ['country' => 'AT']],
        ));
        $lookup = $core->evaluate(new Req());
        self::assertFalse($lookup?->blocked);
        self::assertSame(ErrorKind::RateLimited, $lookup?->error?->kind);
    }

    // The corpus's `capped` case: a capped lookup is a failed one, so it attaches nothing, fails open
    // (or refuses under failClosed), and is logged as an error naming quota_exceeded once a minute
    // however many requests it fails.
    public function testACappedLookupFailsOpenAttachesNothingAndLogsAnErrorOncePerMinute(): void
    {
        $capped = self::corpus()['middleware']['capped'];
        self::assertSame(
            [false, 'next', 'refuse', ['level' => 'error', 'names' => 'quota_exceeded', 'atMostPerSeconds' => 60]],
            [
                $capped['expect']['attached'], $capped['expect']['failOpen'], $capped['expect']['failClosed'],
                $capped['expect']['log'],
            ],
            'the corpus says what this test asserts',
        );
        $body = self::cappedBody();
        $stub = self::serving($body);
        $logged = [];
        $warned = [];
        $core = self::core(new MwOptions(
            client: new Client(new Options(cache: false, retries: 0, httpClient: $stub->client)),
            blockCondition: ['location' => ['country' => 'AT']],
            onWarn: function (string $m) use (&$warned): void {
                $warned[] = $m;
            },
            onError: function (string $m) use (&$logged): void {
                $logged[] = $m;
            },
        ));

        for ($i = 0; $i < 5; $i++) {
            $lookup = $core->evaluate(new Req());
            self::assertNotNull($lookup);
            self::assertFalse($lookup->blocked, 'fails open: the request goes on');
            self::assertNull($lookup->result, 'nothing is attached');
            self::assertInstanceOf(CapReachedException::class, $lookup->error);
            self::assertSame(ErrorKind::QuotaExceeded, $lookup->error->kind);
            self::assertTrue($lookup->error->result->capReached);
        }
        self::assertCount(5, $stub->calls, 'each request looked up, nothing cached');
        self::assertCount(1, $logged, 'one error a minute, however many requests fail open');
        self::assertStringContainsString('quota_exceeded', $logged[0]);
        self::assertSame([], $warned, 'an error, never a warning');

        // A minute on, the next failure is logged again.
        (new \ReflectionProperty(Core::class, 'loggedAt'))->setValue($core, ['internetdata.quota' => microtime(true) - 61]);
        $core->evaluate(new Req());
        self::assertCount(2, $logged);

        $closed = self::core(new MwOptions(
            client: new Client(new Options(cache: false, retries: 0, httpClient: $stub->client)),
            blockCondition: ['location' => ['country' => 'AT']],
            failClosed: true,
            onError: function (string $m) use (&$logged): void {
                $logged[] = $m;
            },
        ));
        $refused = $closed->evaluate(new Req());
        self::assertTrue($refused?->blocked, 'failClosed refuses a capped lookup');
        self::assertNull($refused->result);
        self::assertCount(3, $logged, 'the second middleware keeps its own minute');
    }

    public function testACappedLookupIsLoggedOncePerMinuteAcrossInstancesSharingAStore(): void
    {
        $store = new ArrayStore();
        $body = self::cappedBody();
        $logged = [];
        foreach ([1, 2, 3] as $_) {
            // PHP-FPM builds the core afresh for every request.
            $core = self::core(new MwOptions(
                client: new Client(new Options(
                    cacheStore: $store, retries: 0, httpClient: self::serving($body)->client,
                )),
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));
            $core->evaluate(new Req());
        }
        self::assertCount(1, $logged);
    }

    /**
     * The corpus's `quotaSpent` case: a key past its quota is refused with a `429` and no answer,
     * which the client raises as `quota_exceeded` and never retries. It is a failed lookup like the
     * capped one above, so nothing is attached, it fails open (or refuses under failClosed), and it
     * is logged as an error naming quota_exceeded once a minute however many requests it refuses.
     */
    public function testASpentQuotaIsAFailedLookupLoggedAtErrorLevelOnceAMinute(): void
    {
        $case = self::corpus()['middleware']['quotaSpent'];
        $expect = $case['expect'];
        self::assertSame(429, $case['status']);
        self::assertSame([], $case['headers'], 'a spent quota carries no Retry-After');
        /** @var array<mixed> $condition */
        $condition = self::toIdiom($case['condition']);

        foreach ([false, true] as $failClosed) {
            $why = $failClosed ? 'failClosed' : 'fail open';
            $logged = [];
            $warned = [];
            $stub = new Stub(Stub::lookups([self::PUBLIC_IP => [
                'status' => $case['status'], 'headers' => $case['headers'], 'body' => $case['body'],
            ]]));
            $core = self::core(new MwOptions(
                client: new Client(new Options(cache: false, retries: 3, httpClient: $stub->client)),
                blockCondition: $condition,
                failClosed: $failClosed,
                onMissingField: 'throw',
                onWarn: function (string $m) use (&$warned): void {
                    $warned[] = $m;
                },
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));

            $lookup = $core->evaluate(new Req());

            self::assertNotNull($lookup, $why);
            self::assertSame(
                !$expect[$failClosed ? 'failClosed' : 'failOpen']['passes'],
                $lookup->blocked,
                "{$why}: blocked",
            );
            self::assertSame($expect['failOpen']['attached'], $lookup->result !== null, "{$why}: attached");
            self::assertSame(ErrorKind::QuotaExceeded, $lookup->error?->kind, $why);
            self::assertNotInstanceOf(CapReachedException::class, $lookup->error, "{$why}: a spent quota carries no answer");
            self::assertCount(1, $stub->calls, "{$why}: a spent quota is never retried");
            self::assertSame([], $warned, "{$why}: an error, never a warning");
            self::assertCount(1, $logged, "{$why}: one error-level message");
            self::assertStringContainsString($expect['log']['names'], $logged[0], $why);

            // Within the minute, any number of refused requests log nothing more.
            for ($i = 0; $i < 5; $i++) {
                self::assertSame($failClosed, $core->evaluate(new Req())?->blocked, $why);
            }
            self::assertCount(1, $logged, "{$why}: at most once a minute");

            // A minute on, the next one says so again.
            (new \ReflectionProperty(Core::class, 'loggedAt'))->setValue($core, [
                'internetdata.quota' => microtime(true) - $expect['log']['atMostPerSeconds'] - 1,
            ]);
            $core->evaluate(new Req());
            self::assertCount(2, $logged, "{$why}: a minute on, it says so again");
        }
    }

    // A capped answer and a spent quota are one limiter: a minute holds one message between them.
    public function testACappedAnswerAndASpentQuotaShareTheOnceAMinuteLimit(): void
    {
        $spent = self::corpus()['middleware']['quotaSpent'];
        $capped = ['status' => 200, 'body' => self::cappedBody()];
        $refused = ['status' => $spent['status'], 'headers' => $spent['headers'], 'body' => $spent['body']];

        foreach (['capped first' => [$capped, $refused], 'spent first' => [$refused, $capped]] as $why => $served) {
            $logged = [];
            $stub = new Stub(Stub::lookups([self::PUBLIC_IP => $served]));
            $core = self::core(new MwOptions(
                client: new Client(new Options(cache: false, retries: 0, httpClient: $stub->client)),
                blockCondition: ['isVpn' => true],
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));

            $core->evaluate(new Req());
            self::assertCount(1, $logged, "{$why}: the first failure is logged");
            $core->evaluate(new Req());

            self::assertCount(2, $stub->calls, $why);
            self::assertCount(1, $logged, "{$why}: the two never log twice in a minute");
        }
    }

    public function testASpentQuotaIsLoggedOncePerMinuteAcrossInstancesSharingAStore(): void
    {
        $spent = self::corpus()['middleware']['quotaSpent'];
        $store = new ArrayStore();
        $logged = [];
        foreach ([1, 2, 3] as $_) {
            // PHP-FPM builds the core afresh for every request.
            $stub = new Stub(Stub::lookups([self::PUBLIC_IP => [
                'status' => $spent['status'], 'headers' => $spent['headers'], 'body' => $spent['body'],
            ]]));
            $core = self::core(new MwOptions(
                client: new Client(new Options(cacheStore: $store, retries: 0, httpClient: $stub->client)),
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));
            self::assertNotNull($core->evaluate(new Req())?->error);
        }
        self::assertCount(1, $logged);
    }

    /** The hour passing, as far as the warnings a store holds are concerned: its answers stay. */
    private static function forgetWarnings(ArrayStore $store): void
    {
        foreach (array_keys($store->values) as $key) {
            if (str_starts_with($key, 'internetdata.warned.')) {
                $store->delete($key);
            }
        }
    }

    /**
     * One request as PHP-FPM, mod_php and the built-in server serve it: a core, and a client under it, built
     * afresh over the framework's one PSR-16 store, for a condition the free answer cannot serve.
     *
     * @param list<string> $warnings
     */
    private static function warningRequest(Stub $origin, ArrayStore $store, string $ip, array &$warnings): ?Lookup
    {
        return self::core(new MwOptions(
            client: new Client(new Options(retries: 0, cacheStore: $store, httpClient: $origin->client)),
            blockCondition: ['isHosting' => true],
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ))->evaluate(new Req(ip: $ip));
    }

    /**
     * A misconfiguration is the same on every request and every request builds its own core, so a warning kept
     * in the core was given on every request. The client's PSR-16 store holds each message for an hour.
     */
    public function testAWarningIsGivenOnceAnHourAcrossInstancesSharingAStore(): void
    {
        $store = new ArrayStore();
        $free = self::answer('free-answer');
        $origin = self::serving($free);
        $warnings = [];
        $warned = static fn (): array => array_filter(
            $store->ttlByKey,
            static fn (string $key): bool => str_starts_with($key, 'internetdata.warned.'),
            ARRAY_FILTER_USE_KEY,
        );

        foreach ([1, 2, 3] as $n) {
            self::assertNotNull(self::warningRequest($origin, $store, $free->ip, $warnings), "request {$n}");
        }
        self::assertCount(1, $warnings, 'three requests, one warning');
        self::assertStringContainsString('isHosting', $warnings[0]);
        self::assertSame([3600], array_values($warned()), 'held an hour');

        // Another message is another warning, once.
        self::warningRequest($origin, $store, '10.0.0.7', $warnings);
        self::warningRequest($origin, $store, '10.0.0.7', $warnings);
        self::assertCount(2, $warnings);
        self::assertStringContainsString('not a public address', $warnings[1]);
        self::assertCount(2, $warned());
        foreach (array_keys($warned()) as $key) {
            self::assertMatchesRegularExpression('/^internetdata\.warned\.[0-9a-f]{40}$/', $key);
            self::assertLessThanOrEqual(64, strlen($key), 'PSR-16 holds a key to 64 characters');
            self::assertSame(0, preg_match('/[{}()\/\\\\@:]/', $key), 'and reserves these characters');
        }

        // The keys lapsing is the hour passing: each warns again, once.
        self::forgetWarnings($store);
        self::warningRequest($origin, $store, $free->ip, $warnings);
        self::warningRequest($origin, $store, $free->ip, $warnings);
        self::assertCount(3, $warnings, 'an hour on, it warns again');
    }

    /** A store that is down, or keeps nothing, never breaks a request or silences a warning: each core warns once. */
    public function testAStoreThatFailsLeavesTheWarningsToTheCore(): void
    {
        foreach (['down' => 'failing', 'keeps nothing' => 'refusing'] as $why => $flag) {
            $store = new ArrayStore();
            $store->{$flag} = true;
            $free = self::answer('free-answer');
            $origin = self::serving($free);
            $warnings = [];

            foreach ([1, 2, 3] as $n) {
                self::assertNotNull(self::warningRequest($origin, $store, $free->ip, $warnings), "{$why}: request {$n}");
            }
            self::assertCount(3, $warnings, "{$why}: each request, a core of its own, warns");

            $core = self::core(new MwOptions(
                client: new Client(new Options(retries: 0, cacheStore: $store, httpClient: $origin->client)),
                blockCondition: ['isHosting' => true],
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            foreach ([1, 2, 3] as $n) {
                $core->evaluate(new Req(ip: $free->ip));
            }
            self::assertCount(4, $warnings, "{$why}: one core warns once, whatever the store does");
        }
    }

    // A failed lookup that is not `quota_exceeded` or a refused key writes no error line: a throttle
    // is a `429` too, told apart by its `Retry-After`, and an outage is not the quota.
    public function testALookupThatIsNotAQuotaFailureLogsNothingAtErrorLevel(): void
    {
        foreach ([
            'a full answer' => Stub::ok(Stub::answer(self::PUBLIC_IP, ['is_vpn' => false, 'cap_reached' => false])),
            'a keyless answer' => Stub::ok(Stub::answer(self::PUBLIC_IP)),
            'an outage' => ['status' => 500, 'body' => ['error' => 'boom']],
            'a bad request' => ['status' => 400, 'body' => ['error' => 'not a valid IP address']],
            'a throttle' => ['status' => 429, 'headers' => ['Retry-After' => '1'], 'body' => ['error' => 'slow down']],
            'a refused connection' => Stub::transportFailure(),
        ] as $why => $served) {
            $logged = [];
            $core = self::core(new MwOptions(
                client: self::client(new Stub(Stub::lookups([self::PUBLIC_IP => $served]))),
                blockCondition: ['isVpn' => true],
                onWarn: static function (string $m): void {
                },
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));

            $lookup = $core->evaluate(new Req());

            self::assertNotNull($lookup, $why);
            self::assertNotSame(ErrorKind::QuotaExceeded, $lookup->error?->kind, $why);
            self::assertSame([], $logged, $why);
        }
    }

    /** The corpus's words for a lookup that failed, as this core says them. */
    private static function failureLine(string $kind, bool $failClosed): string
    {
        $outcome = $failClosed ? 'refused' : 'let through';
        return match ($kind) {
            'unauthorized', 'forbidden' => "a lookup raised {$kind}: the API refused this API key, so requests "
                . "are not being checked. This one was {$outcome}, with nothing attached. Set a key that works "
                . '(logged at most once a minute).',
            // The corpus's one `bad_request` that is said: a 404.
            'bad_request' => "a lookup raised {$kind}: the base URL answered 404, which the API never does for "
                . "an address, so requests are not being checked. This one was {$outcome}, with nothing attached. "
                . 'Check the base URL (logged at most once a minute).',
            default => "a lookup raised {$kind}, so this request was {$outcome} without being checked "
                . '(logged at most once a minute).',
        };
    }

    /**
     * @param array<string, mixed> $case A `status`, and the `headers` and `body` it is served with.
     * @param list<string> $errors
     * @param list<string> $warnings
     */
    private static function failing(array $case, bool $failClosed, array &$errors, array &$warnings, ?ArrayStore $store = null): Core
    {
        $stub = new Stub(Stub::lookups([self::PUBLIC_IP => [
            'status' => $case['status'], 'headers' => $case['headers'] ?? [], 'body' => $case['body'],
        ]]));
        return self::core(new MwOptions(
            client: new Client(new Options(cache: $store !== null, retries: 0, cacheStore: $store, httpClient: $stub->client)),
            blockCondition: ['isVpn' => true],
            failClosed: $failClosed,
            onWarn: static function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
            onError: static function (string $m) use (&$errors): void {
                $errors[] = $m;
            },
        ));
    }

    public function testAFailedLookupIsSaidAtItsLevelOnceAMinute(): void
    {
        $failed = self::corpus()['middleware']['failedLookups'];
        self::assertNotEmpty($failed['cases']);
        foreach ($failed['cases'] as $case) {
            foreach ([false, true] as $failClosed) {
                $why = "{$case['name']}, " . ($failClosed ? 'failClosed' : 'fail open');
                $errors = $warnings = [];
                $core = self::failing($case, $failClosed, $errors, $warnings);
                $want = $case['log'] === null ? [] : [self::failureLine($case['log']['names'], $failClosed)];
                $wanted = ($case['log']['level'] ?? '') === 'error' ? [$want, []] : [[], $want];

                for ($i = 0; $i < 5; $i++) {
                    $lookup = $core->evaluate(new Req());
                    self::assertSame(
                        !$failed['expect'][$failClosed ? 'failClosed' : 'failOpen']['passes'],
                        $lookup?->blocked,
                        $why,
                    );
                    self::assertNotNull($lookup->error, $why);
                    self::assertNull($lookup->result, $why);
                }
                self::assertSame($wanted, [$errors, $warnings], "{$why}: five requests, one line");

                // A minute on, the next failure says so again.
                (new \ReflectionProperty(Core::class, 'loggedAt'))->setValue($core, [
                    'internetdata.refused_key' => microtime(true) - 61,
                    'internetdata.failed' => microtime(true) - 61,
                ]);
                $core->evaluate(new Req());
                self::assertCount(2 * count($want), [...$errors, ...$warnings], "{$why}: a minute on");
            }
        }
    }

    public function testA404IsSaidWithoutTheBaseUrlAndOnTheRefusedKeysClockAndNoOtherBadRequestIs(): void
    {
        $errors = $warnings = [];
        $stub = new Stub(Stub::lookups([self::PUBLIC_IP => [
            ['status' => 400, 'body' => ['error' => 'no']],
            ['status' => 405, 'body' => ['error' => 'no']],
            ['status' => 414, 'body' => ['error' => 'no']],
            ['status' => 404, 'body' => ['error' => 'served-text']],
            ['status' => 401, 'body' => ['error' => 'unknown API key']],
        ]]));
        $core = self::core(new MwOptions(
            client: new Client(new Options(
                baseUrl: 'https://someone:hunter2@gateway.example.test',
                cache: false,
                retries: 0,
                httpClient: $stub->client,
            )),
            onWarn: static function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
            onError: static function (string $m) use (&$errors): void {
                $errors[] = $m;
            },
        ));

        foreach ([400, 405, 414] as $status) {
            self::assertSame($status, $core->evaluate(new Req())?->error?->status);
        }
        self::assertSame([], [...$errors, ...$warnings]);
        // The refused key that follows is inside the same minute, so it adds no line.
        $core->evaluate(new Req());
        $core->evaluate(new Req());

        self::assertCount(1, $errors);
        self::assertStringContainsString('404', $errors[0]);
        self::assertSame([], $warnings);
        foreach (['hunter2', 'gateway.example.test', 'served-text', self::PUBLIC_IP] as $text) {
            self::assertStringNotContainsString($text, $errors[0]);
        }
    }

    // A visitor behind a trusted header may write a zone, which is sent, and a gateway may answer that
    // path 404: the visitor could otherwise set the line off.
    public function testA404ToAZonedAddressIsNotSaid(): void
    {
        $errors = $warnings = [];
        $stub = new Stub();
        $core = self::core(new MwOptions(
            client: self::client($stub),
            onWarn: static function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
            onError: static function (string $m) use (&$errors): void {
                $errors[] = $m;
            },
        ));

        $lookup = $core->evaluate(new Req(ip: '2606:4700:4700::1111%x/y'));

        self::assertSame(['/2606:4700:4700::1111%x/y'], $stub->calls);
        self::assertSame(404, $lookup?->error?->status);
        self::assertFalse($lookup->blocked, 'it fails open');
        self::assertSame([], [...$errors, ...$warnings]);

        $core->evaluate(new Req(ip: '2606:4700:4700::1111'));
        self::assertCount(1, $errors);
        self::assertStringContainsString('404', $errors[0]);
        self::assertSame([], $warnings);
    }

    public function testAnUnreachableApiIsAWarningOnceAMinute(): void
    {
        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client(new Stub(Stub::lookups([self::PUBLIC_IP => Stub::transportFailure()]))),
            onWarn: static function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        foreach ([1, 2, 3] as $_) {
            $core->evaluate(new Req());
        }
        self::assertSame([self::failureLine('network', false)], $warnings);
    }

    // Each line has a clock of its own, so a refused key does not hide an outage or a spent quota.
    public function testARefusedKeyAPassingFailureAndASpentQuotaEachHaveAClock(): void
    {
        $quota = self::corpus()['middleware']['quotaSpent'];
        $stub = new Stub(Stub::lookups([self::PUBLIC_IP => [
            ['status' => 401, 'body' => ['error' => 'unknown API key']],
            ['status' => 503, 'body' => ['rc' => 'UNAVAILABLE']],
            ['status' => $quota['status'], 'headers' => $quota['headers'], 'body' => $quota['body']],
        ]]));
        $errors = $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client($stub),
            onWarn: static function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
            onError: static function (string $m) use (&$errors): void {
                $errors[] = $m;
            },
        ));
        foreach ([1, 2, 3] as $_) {
            $core->evaluate(new Req());
        }
        self::assertCount(2, $errors);
        self::assertStringContainsString('unauthorized', $errors[0]);
        self::assertStringContainsString('quota_exceeded', $errors[1]);
        self::assertSame([self::failureLine('server_error', false)], $warnings);
    }

    public function testAFailedLookupIsSaidOncePerMinuteAcrossInstancesSharingAStore(): void
    {
        foreach (['unknown-key' => 'errors', 'server-fault' => 'warnings'] as $name => $sink) {
            $cases = array_column(self::corpus()['middleware']['failedLookups']['cases'], null, 'name');
            $store = new ArrayStore();
            $errors = $warnings = [];
            foreach ([1, 2, 3] as $_) {
                // PHP-FPM builds the core afresh for every request.
                self::failing($cases[$name], false, $errors, $warnings, $store)->evaluate(new Req());
            }
            self::assertCount(1, $sink === 'errors' ? $errors : $warnings, $name);
        }
    }

    public function testAFailedLookupGoesToTheErrorLogWithoutASink(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'log');
        $was = ini_set('error_log', $log);
        try {
            foreach ([401 => 'unauthorized', 503 => 'server_error'] as $status => $kind) {
                self::core(new MwOptions(client: self::client(new Stub(Stub::lookups([
                    self::PUBLIC_IP => ['status' => $status, 'body' => ['error' => 'no']],
                ])))))->evaluate(new Req());
            }
            $written = (string) file_get_contents($log);
        } finally {
            ini_set('error_log', (string) $was);
            unlink($log);
        }
        self::assertStringContainsString('[internetdata] error: ' . self::failureLine('unauthorized', false), $written);
        self::assertStringContainsString('[internetdata] ' . self::failureLine('server_error', false), $written);
    }

    public function testAMiddlewareWithNoKeyWarnsOnceWhenItIsBuilt(): void
    {
        $noKey = self::corpus()['middleware']['noKey'];
        $warnings = [];
        $onWarn = static function (string $m) use (&$warnings): void {
            $warnings[] = $m;
        };
        foreach ($noKey['keys'] as $key) {
            $warnings = [];
            self::core(new MwOptions(apiKey: $key, onWarn: $onWarn));
            self::assertCount($noKey['warnings'], $warnings, var_export($key, true));
            self::assertSame(
                'no API key is set, so addresses are looked up on the small quota this server\'s own address '
                . 'has, with the basic fields alone. Pass apiKey, or a client of your own: https://app.internetdata.io',
                $warnings[0],
            );
            self::assertStringContainsString($noKey['names'], $warnings[0]);
        }

        // A key, or a client of the caller's, is nothing to warn of.
        $warnings = [];
        self::core(new MwOptions(apiKey: 'k', onWarn: $onWarn));
        self::core(new MwOptions(client: new Client(new Options()), onWarn: $onWarn));
        self::assertSame([], $warnings);

        // Under PHP-FPM every request builds a core, and the client's store holds the once.
        $store = new ArrayStore();
        foreach ([1, 2, 3] as $_) {
            self::core(new MwOptions(cacheStore: $store, onWarn: $onWarn));
        }
        self::assertCount(1, $warnings);
    }

    public function testALongAgentIsCutToItsFirstKilobyteOnACharacterBoundary(): void
    {
        $long = self::corpus()['middleware']['longAgent'];
        foreach ($long['agents'] as $agent) {
            $header = $agent['prefix'] . str_repeat($agent['repeat'], $agent['times']);
            $stub = self::serving(Stub::answer(self::PUBLIC_IP, ['is_vpn' => true]));
            $lookup = self::core(new MwOptions(
                client: self::client($stub),
                blockCondition: self::toIdiom($long['condition']),
                allowBots: true,
                onWarn: static function (string $m): void {
                },
            ))->evaluate(new Req(ip: $long['ip']), $header);

            self::assertSame($long['expect']['blocked'], $lookup?->blocked);
            self::assertCount($long['expect']['requests'], $stub->calls);
            self::assertSame(substr($header, 0, $agent['sentBytes']), self::sentQuery($stub)['user_agent'] ?? null);
        }
    }

    public function testAnOptionTheCoreCallsThatCannotBeCalledIsRefusedWhenBuilt(): void
    {
        foreach (['skip', 'ipSelector', 'onWarn', 'onError'] as $name) {
            foreach (['App\\Missing::method', ['App\\Missing', 'method'], 'not a function'] as $given) {
                try {
                    self::core(new MwOptions(...['client' => new Client(new Options()), $name => $given]));
                    self::fail("the core took a {$name} it cannot call");
                } catch (\InvalidArgumentException $e) {
                    self::assertStringContainsString("{$name} must be callable", $e->getMessage());
                }
            }
        }
    }

    // A term of `''` never matches an absent member: an answer without a company or an AS type reads
    // them null, so `company.name: ''` and `asn.type: ''` are plan gaps, never matches. Before 3.0.0 the
    // absent company read as an object whose name was `''`, and the term matched it.
    public function testAnEmptyStringTermNeverMatchesAMemberTheAnswerLeavesOut(): void
    {
        $free = self::client(self::serving(self::answer('free-answer')))->lookup(self::PUBLIC_IP);
        self::assertNull($free->company);
        foreach ([
            'company.name' => ['company' => ['name' => '']],
            'abuse.email' => ['abuse' => ['email' => '']],
            'asn.type' => ['asn' => ['type' => '']],
        ] as $label => $condition) {
            self::assertFalse(Condition::matches($condition, $free), $label);
            self::assertSame([(string) array_key_first($condition) . ($label === 'asn.type' ? '.type' : '')],
                Condition::missingMembers($condition, $free), $label);
        }

        // Served as an empty string, the member is present and the term matches it.
        $served = self::answer('paid-full-shape');
        $served->company->name = '';
        $paid = self::client(self::serving($served))->lookup($served->ip);
        self::assertTrue(Condition::matches(['company' => ['name' => '']], $paid));
        self::assertSame([], Condition::missingMembers(['company' => ['name' => '']], $paid));
    }

    public function testAPrivateClientAddressWarnsOnceAndNeverReachesTheNetwork(): void
    {
        $stub = self::serving(self::answer('paid-full-shape'));
        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client($stub),
            blockCondition: ['location' => ['country' => 'AT']],
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        foreach ([1, 2] as $_) {
            $lookup = $core->evaluate(new Req([], '10.0.0.7'));
            self::assertFalse($lookup?->blocked);
            self::assertTrue($lookup?->result?->isBogon);
        }
        self::assertSame([], $stub->calls);
        self::assertCount(1, $warnings, 'a per-request warning is an outage of its own');
        self::assertStringContainsString('not a public address', $warnings[0]);
    }

    public function testTheNonPublicAddressWarningIsGivenOnceWhateverTheAddress(): void
    {
        $case = self::corpus()['middleware']['bogonWarning'];
        $free = self::answer('free-answer');
        $stub = self::serving($free);
        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client($stub),
            ipSelector: self::selectors()->header('X-Client-IP'),
            blockCondition: ['isHosting' => true],
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));

        foreach ($case['ips'] as $ip) {
            self::assertTrue($core->evaluate(new Req(['x-client-ip' => $ip]))?->result?->isBogon, $ip);
        }
        self::assertSame([], $stub->calls);
        self::assertCount($case['warnings'], $warnings, $case['why']);
        self::assertStringContainsString("as {$case['ips'][0]}, which is not a public address", $warnings[0]);

        foreach ([1, 2] as $_) {
            $core->evaluate(new Req(['x-client-ip' => $free->ip]));
        }
        self::assertCount($case['warnings'] + 1, $warnings, 'a warning of another kind still comes out, once');
        self::assertStringContainsString('isHosting', $warnings[$case['warnings']]);
    }

    public function testTwentyThousandPrivateAddressesAreOneWarningAndOneRememberedEntry(): void
    {
        $stub = new Stub();
        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client($stub),
            ipSelector: self::selectors()->header('X-Client-IP'),
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        for ($n = 0; $n < 20_000; $n++) {
            $core->evaluate(new Req(['x-client-ip' => '10.' . intdiv($n, 250) . '.' . ($n % 250) . '.1']));
        }

        self::assertCount(1, $warnings);
        self::assertCount(1, (new \ReflectionProperty(Core::class, 'warned'))->getValue($core));
        self::assertSame([], $stub->calls);
    }

    /**
     * Under PHP-FPM every request builds its own core, so the record of a warning is the client's
     * PSR-16 store, and it holds one entry however many addresses arrive.
     */
    public function testTwentyThousandPrivateAddressesLeaveOneWarningInTheClientsStore(): void
    {
        $store = new ArrayStore();
        $client = new Client(new Options(cacheStore: $store, httpClient: (new Stub())->client));
        $warnings = [];
        for ($n = 0; $n < 20_000; $n++) {
            self::core(new MwOptions(
                client: $client,
                ipSelector: self::selectors()->header('X-Client-IP'),
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ))->evaluate(new Req(['x-client-ip' => 'fd00::' . dechex($n + 1)]));
        }

        self::assertCount(1, $warnings);
        self::assertCount(1, $store->values);
        self::assertMatchesRegularExpression('/^internetdata\.warned\.[0-9a-f]{40}$/', array_key_first($store->values));
    }

    /** A zone is any text at all, so a header a visitor writes could otherwise put its own words in the log. */
    public function testTheNonPublicAddressWarningNamesAZonedAddressWithoutItsZone(): void
    {
        $case = self::corpus()['middleware']['bogonWarning']['zoned'];
        $warnings = [];
        $lookup = self::core(new MwOptions(
            client: self::client(new Stub()),
            ipSelector: self::selectors()->header('X-Client-IP'),
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ))->evaluate(new Req(['x-client-ip' => $case['ip']]));

        self::assertTrue($lookup?->result?->isBogon);
        self::assertSame($case['ip'], $lookup->ip, 'the lookup keeps the text as selected');
        self::assertCount(1, $warnings);
        self::assertStringContainsString("as {$case['names']}, which is not a public address", $warnings[0]);
        self::assertStringNotContainsString('%', $warnings[0]);
        self::assertStringNotContainsString("\x1b", $warnings[0]);
        self::assertStringNotContainsString('forged', $warnings[0]);
    }

    public function testAMissingMemberWarnsOnceOrThrowsOnRequest(): void
    {
        $free = self::client(self::serving(self::answer('free-answer')));
        $warnings = [];
        $warned = self::core(new MwOptions(
            client: $free,
            blockCondition: ['isHosting' => true],
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        $warned->evaluate(new Req());
        $warned->evaluate(new Req());
        self::assertCount(1, $warnings);
        self::assertStringContainsString('isHosting', $warnings[0]);

        $strict = self::core(new MwOptions(
            client: $free,
            blockCondition: ['isHosting' => true],
            onMissingField: 'throw',
        ));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/does not include/');
        $strict->evaluate(new Req());
    }

    // location is on every plan and its city is not, so a city condition on the free plan
    // can never fire: it is reported by its path, not passed over because location
    // itself was served.
    public function testAPaidMemberInsideAnObjectEveryPlanGetsIsWarnedAboutByItsPath(): void
    {
        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client(self::serving(self::answer('free-answer'))),
            blockCondition: ['location' => ['city' => 'Vienna']],
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        self::assertFalse($core->evaluate(new Req())?->blocked);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('location.city', $warnings[0]);
    }

    public function testSelectorsReadWhatTheySayTheyRead(): void
    {
        $selectors = self::selectors();
        $request = new Req(['x-forwarded-for' => '203.0.113.9, 70.41.3.18, 150.172.238.178'], '10.0.0.1');

        self::assertSame('10.0.0.1', ($selectors->default())($request));
        self::assertSame('203.0.113.9', ($selectors->xff())($request));
        self::assertSame('150.172.238.178', ($selectors->xff(1))($request));
        self::assertSame('70.41.3.18', ($selectors->xff(2))($request));
        self::assertSame('10.0.0.1', ($selectors->header('CF-Connecting-IP'))($request));

        $cf = new Req(['cf-connecting-ip' => '198.51.100.4'], '10.0.0.1');
        self::assertSame('198.51.100.4', ($selectors->header('CF-Connecting-IP'))($cf));
        self::assertSame('10.0.0.1', ($selectors->xff())(new Req([], '10.0.0.1')));
    }

    public function testAShortForwardedHeaderFallsBackToTheConnectionAndWarnsOnce(): void
    {
        $section = self::corpus()['middleware']['shortForwardedFor'];
        $selectors = new Selectors(static fn (Req $request): RequestView => new RequestView(
            static fn (string $name): ?string => $request->headers[strtolower($name)] ?? null,
            static fn (): string => '1.1.1.1', // A framework that trusts the visitor's header.
            static fn (): string => $section['peer'],
        ));
        $requests = ['missing' => new Req()];
        foreach ($section['cases'] as $i => $case) {
            $requests[$i] = new Req(['x-forwarded-for' => $section['header']]);
        }
        foreach ($section['cases'] + ['missing' => $section['missing']] as $i => $case) {
            $asked = $case['asked'];
            $warnings = [];
            $stub = self::serving(Stub::answer($asked));
            $core = self::core(new MwOptions(
                client: self::client($stub),
                ipSelector: $selectors->xff($case['depth']),
                onWarn: static function (string $message) use (&$warnings): void {
                    $warnings[] = $message;
                },
            ));

            for ($n = 0; $n < 2; $n++) {
                self::assertSame($asked, $core->evaluate($requests[$i])?->result?->ip, "depth {$case['depth']}");
            }
            self::assertSame(["/{$asked}", "/{$asked}"], $stub->calls);
            self::assertCount($case['warnings'], $warnings);
            if ($case['warnings'] > 0) {
                self::assertSame("X-Forwarded-For held fewer addresses than depth, so the connection's own "
                    . 'address was looked up. If that is your proxy, depth is set too high.', $warnings[0]);
            }
        }
        $short = new Req(['x-forwarded-for' => '1.1.1.1'], $section['peer']);
        self::assertSame($section['peer'], (self::selectors()->xff(2))($short));
        $noPeer = new Selectors(static fn (): RequestView => new RequestView(
            static fn (): string => '1.1.1.1',
            static fn (): string => '1.1.1.1',
            static fn (): ?string => null,
        ));
        self::assertNull(($noPeer->xff(2))($short));
    }

    /** A proxy may write a visitor's address with its port, whichever selector reads it. */
    public function testAnAddressWrittenWithItsPortIsReadWithoutIt(): void
    {
        $section = self::corpus()['middleware']['forwardedPort'];
        /** @var array<mixed> $condition */
        $condition = self::toIdiom($section['condition']);
        $selectors = self::selectors();
        foreach ($section['cases'] as $case) {
            ['address' => $address, 'asked' => $asked] = $case;
            foreach ([
                'default' => [$selectors->default(), new Req([], $address)],
                'header' => [$selectors->header('X-Client-Address'), new Req(['x-client-address' => $address])],
                'xff' => [$selectors->xff(), new Req(['x-forwarded-for' => "{$address}, 10.0.0.1"])],
                'a selector of its own' => [static fn (Req $r): string => " {$address} ", new Req()],
            ] as $name => [$selector, $request]) {
                $why = "{$case['name']}, {$name}";
                $stub = new Stub(Stub::lookups([$asked => Stub::ok(Stub::answer($asked, ['is_vpn' => true]))]));
                $core = new Core(new MwOptions(
                    client: self::client($stub),
                    ipSelector: $selector,
                    blockCondition: $condition,
                ), $selectors->default());

                $lookup = $core->evaluate($request);

                self::assertSame($section['expect']['blocked'], $lookup?->blocked, $why);
                self::assertCount($section['expect']['requests'], $stub->calls, $why);
                self::assertSame("/{$asked}", $stub->calls[0], $why);
                self::assertSame($asked, $lookup?->ip, $why);
            }
        }

        $private = $section['private'];
        $stub = new Stub();
        $warnings = [];
        $core = self::core(new MwOptions(
            client: self::client($stub),
            blockCondition: $condition,
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        $lookup = $core->evaluate(new Req([], $private['address']));

        self::assertSame($private['names'], $lookup?->ip);
        self::assertCount($private['requests'], $stub->calls);
        self::assertCount($private['warnings'], $warnings);
        self::assertStringContainsString("as {$private['names']}, which is not a public address", $warnings[0]);
    }

    public function testAnythingElseARequestCarriesIsReadAsItStands(): void
    {
        $stub = new Stub();
        foreach ([
            '45.83.91.1:',
            '45.83.91.1:123456',
            '45.83.91.1:http',
            "45.83.91.1:\u{0661}",
            '999.1.1.1:80',
            '[45.83.91.1]:80',
            '[2001:4860:4860::8888]:',
            '[example.com]:443',
            'example.com:443',
            '45.83.91.1:' . str_repeat('1', 1_000_000),
            '[' . str_repeat(':', 1_000_000) . ']',
        ] as $address) {
            $lookup = self::core(new MwOptions(client: self::client($stub)))->evaluate(new Req([], $address));

            $why = substr($address, 0, 40);
            self::assertSame($address, $lookup?->ip, $why);
            self::assertSame(ErrorKind::BadRequest, $lookup?->error?->kind, $why);
        }
        self::assertSame([], $stub->calls);

        // Only a proxy writes a port, so the client itself still refuses one.
        self::assertFalse(self::client($stub)->isBogon('10.0.0.5:443'));
        $this->expectException(InternetDataException::class);
        self::client($stub)->lookup('45.83.91.1:51234');
    }

    public function testAnUnresolvableAddressWarnsAndDoesNotBlock(): void
    {
        $warnings = [];
        $core = new Core(
            new MwOptions(
                apiKey: 'k',
                blockCondition: ['location' => ['country' => 'AT']],
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ),
            fn (Req $r): ?string => null,
        );
        $lookup = $core->evaluate(new Req());
        self::assertFalse($lookup?->blocked);
        self::assertInstanceOf(InternetDataException::class, $lookup?->error);
        self::assertStringContainsString('could not resolve a client address', $warnings[0]);
    }

    // Every other test hands the core a client, so a key or a bound the core dropped on
    // its way to the client it builds would pass them all.
    public function testACoreBuiltFromAKeySendsItAndGivesUpAtItsOwnBound(): void
    {
        $origin = new Origin(['stallSeconds' => 6]);
        $core = self::core(new MwOptions(apiKey: 'k', baseUrl: $origin->baseUrl));
        $started = microtime(true);
        try {
            $lookup = $core->evaluate(new Req());
        } finally {
            $elapsed = microtime(true) - $started;
            $origin->stop();
        }

        self::assertFalse($lookup?->blocked);
        self::assertSame(ErrorKind::Network, $lookup?->error?->kind);
        $sent = $origin->requests();
        self::assertCount(1, $sent, 'a request path retries nothing by default');
        self::assertSame('/' . self::PUBLIC_IP, $sent[0]['path']);
        self::assertSame('Bearer k', $sent[0]['headers']['authorization'] ?? null);
        self::assertGreaterThanOrEqual(2.2, $elapsed, 'gave up before its 2.5 s bound');
        self::assertLessThan(4.0, $elapsed, 'held the request past its 2.5 s bound');
    }

    // The client refuses what is not an address before sending it, so a header that
    // carried something else is a failed lookup like any other: let through.
    public function testASelectorAnsweringSomethingThatIsNotAnAddressFailsOpen(): void
    {
        $stub = new Stub();
        $core = self::core(new MwOptions(
            client: self::client($stub),
            ipSelector: fn (Req $r): string => 'example.com',
            blockCondition: ['location' => ['country' => 'AT']],
        ));
        $lookup = $core->evaluate(new Req());
        self::assertFalse($lookup?->blocked);
        self::assertSame(ErrorKind::BadRequest, $lookup?->error?->kind);
        self::assertSame([], $stub->calls);
    }

    private const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    /** @return array<string, mixed> An answer for the public peer carrying this verdict, or none. */
    private static function judged(?string $verdict, bool $isHosting = true): array
    {
        $members = ['is_hosting' => $isHosting];
        if ($verdict !== null) {
            $members['user_agent'] = ['agent' => 'Googlebot', 'kind' => 'bot', 'verdict' => $verdict];
        }
        return Stub::answer(self::PUBLIC_IP, $members);
    }

    /** @return array<string, mixed> */
    private static function sentQuery(Stub $stub): array
    {
        parse_str($stub->requests[0]->getUri()->getQuery(), $query);
        return $query;
    }

    public function testAllowBotsSendsTheRequestsOwnUserAgent(): void
    {
        $stub = self::serving(self::judged('verified'));
        $request = new Req(['user-agent' => self::GOOGLEBOT]);
        $lookup = self::core(new MwOptions(client: self::client($stub), allowBots: true))
            ->evaluate($request, $request->headers['user-agent']);

        self::assertSame(['/' . self::PUBLIC_IP], $stub->calls, 'a public peer, looked up');
        self::assertSame(['user_agent' => self::GOOGLEBOT], self::sentQuery($stub));
        self::assertSame('verified', $lookup?->result?->userAgent?->verdict);
    }

    public function testAllowBotsOffSendsNoUserAgent(): void
    {
        $stub = self::serving(self::judged(null));
        self::core(new MwOptions(client: self::client($stub)))->evaluate(new Req(), self::GOOGLEBOT);

        self::assertSame(['/' . self::PUBLIC_IP], $stub->calls);
        self::assertSame([], self::sentQuery($stub));
    }

    public function testAnAbsentOrEmptyUserAgentSendsNoneAndWarnsNothing(): void
    {
        foreach ([null, ''] as $agent) {
            $warnings = [];
            $stub = self::serving(self::judged(null));
            self::core(new MwOptions(
                client: self::client($stub),
                allowBots: true,
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ))->evaluate(new Req(), $agent);

            self::assertSame([], self::sentQuery($stub), var_export($agent, true));
            self::assertSame([], $warnings, var_export($agent, true));
        }
    }

    public function testAVerifiedCrawlerPassesAConditionItOtherwiseMeets(): void
    {
        foreach ([['verified', false], ['spoofed', true], ['not_bot', true], ['unverifiable', true], [null, true]] as [$verdict, $blocked]) {
            $stub = self::serving(self::judged($verdict));
            $lookup = self::core(new MwOptions(
                client: self::client($stub),
                blockCondition: ['isHosting' => true],
                allowBots: true,
                onMissingField: 'ignore',
            ))->evaluate(new Req(), self::GOOGLEBOT);

            $why = var_export($verdict, true);
            self::assertSame($blocked, $lookup?->blocked, $why);
            self::assertTrue($lookup->result?->isHosting, "{$why}: the answer is still attached");
        }
    }

    public function testWithAllowBotsOffAVerifiedAnswerIsStillRefused(): void
    {
        $stub = self::serving(self::judged('verified'));
        $lookup = self::core(new MwOptions(client: self::client($stub), blockCondition: ['isHosting' => true]))
            ->evaluate(new Req(), self::GOOGLEBOT);

        self::assertTrue($lookup?->blocked);
    }

    public function testAConditionNamingTheUserAgentWorksWithAllowBots(): void
    {
        foreach ([['spoofed', true], ['not_bot', false], ['verified', false]] as [$verdict, $blocked]) {
            $stub = self::serving(self::judged($verdict, isHosting: false));
            $lookup = self::core(new MwOptions(
                client: self::client($stub),
                blockCondition: ['userAgent' => ['verdict' => 'spoofed']],
                allowBots: true,
            ))->evaluate(new Req(), self::GOOGLEBOT);

            self::assertSame($blocked, $lookup?->blocked, $verdict);
        }
    }

    public function testAnAnswerWithoutAVerdictWarnsOnceOrThrows(): void
    {
        $warnings = [];
        $stub = self::serving(self::judged(null, isHosting: false));
        $core = self::core(new MwOptions(
            client: self::client($stub),
            allowBots: true,
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));
        $core->evaluate(new Req(), self::GOOGLEBOT);
        $core->evaluate(new Req(), self::GOOGLEBOT);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('user_agent', $warnings[0]);

        $quiet = [];
        self::core(new MwOptions(
            client: self::client($stub),
            allowBots: true,
            onMissingField: 'ignore',
            onWarn: function (string $m) use (&$quiet): void {
                $quiet[] = $m;
            },
        ))->evaluate(new Req(), self::GOOGLEBOT);
        self::assertSame([], $quiet);

        $this->expectException(\RuntimeException::class);
        self::core(new MwOptions(client: self::client($stub), allowBots: true, onMissingField: 'throw'))
            ->evaluate(new Req(), self::GOOGLEBOT);
    }

    private const PEER = '66.249.66.1';
    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36';

    private static function crawler(int $n): string
    {
        return "Mozilla/5.0 (compatible; Examplebot/{$n}.0)";
    }

    /** @return array<string, mixed> */
    private static function crawlerCorpus(): array
    {
        return self::corpus()['crawlerAgents'];
    }

    /**
     * A bot's address, answering `verified` to any agent that arrives, with `$extra` members
     * on every answer, and recording the agent each lookup carried (null for none).
     *
     * @param list<?string> $agents
     * @param array<string, mixed> $extra
     * @param string $verdict What an agent that arrives is judged
     * @param ?CacheInterface $store The client's PSR-16 store, when it keeps its answers in one
     */
    private static function botsAddress(
        array &$agents,
        array $extra = [],
        string $verdict = 'verified',
        ?CacheInterface $store = null,
    ): Client {
        $handler = function (RequestInterface $request) use (&$agents, $extra, $verdict) {
            parse_str($request->getUri()->getQuery(), $query);
            $agent = $query['user_agent'] ?? null;
            $agents[] = $agent;
            $body = Stub::answer(ltrim($request->getUri()->getPath(), '/'), ['is_bot' => true] + $extra);
            if ($agent !== null) {
                $body['user_agent'] = ['agent' => 'Googlebot', 'kind' => 'bot', 'verdict' => $verdict];
            }
            return Create::promiseFor(new Response(
                200,
                ['Content-Type' => 'application/json'],
                json_encode($body, JSON_THROW_ON_ERROR),
            ));
        };
        $http = new GuzzleClient(['handler' => HandlerStack::create($handler)]);
        return new Client($store === null
            ? new Options(cache: false, retries: 0, httpClient: $http)
            : new Options(retries: 0, cacheStore: $store, httpClient: $http));
    }

    public function testOnlyAnAgentNamingACrawlerIsSentAsTheCorpusSays(): void
    {
        $corpus = self::crawlerCorpus();
        self::assertNotEmpty($corpus['crawlers']);
        self::assertNotEmpty($corpus['others']);
        foreach ($corpus['crawlers'] as $agent) {
            self::assertTrue(Core::namesCrawler($agent), $agent);
        }
        foreach ($corpus['others'] as $agent) {
            self::assertFalse(Core::namesCrawler($agent), $agent);
        }
        foreach ($corpus['terms'] as $term) {
            self::assertTrue(Core::namesCrawler('x ' . strtoupper($term) . ' y'), $term);
        }

        $agents = [];
        $lookup = self::core(new MwOptions(
            client: self::botsAddress($agents),
            blockCondition: ['isBot' => true],
            allowBots: true,
            onMissingField: 'ignore',
        ))->evaluate(new Req(ip: self::PEER), self::CHROME);
        self::assertSame([null], $agents, 'a browser\'s agent stays off the lookup');
        self::assertTrue($lookup?->blocked);
    }

    public function testOneAddressIsLookedUpWithAtMostFourCrawlerAgentsAndNonePassesPastThem(): void
    {
        self::assertSame(4, Core::MAX_AGENTS_PER_ADDRESS);
        $agents = [];
        $core = self::core(new MwOptions(
            client: self::botsAddress($agents),
            blockCondition: ['isBot' => true],
            allowBots: true,
            onMissingField: 'ignore',
        ));
        $eval = fn (int $n, string $ip = self::PEER): ?Lookup => $core->evaluate(new Req(ip: $ip), self::crawler($n));

        for ($n = 1; $n <= 4; $n++) {
            self::assertFalse($eval($n)?->blocked, "agent {$n}");
        }
        $past = $eval(5);
        self::assertTrue($past?->blocked, 'an agent past the bound is never let through as verified');
        self::assertNull($past->result?->userAgent);
        self::assertFalse($eval(1)?->blocked, 'a known agent is still sent');
        self::assertSame(
            [self::crawler(1), self::crawler(2), self::crawler(3), self::crawler(4), null, self::crawler(1)],
            $agents,
        );

        self::assertFalse($eval(5, '66.249.66.2')?->blocked, 'each address has its own bound');
        self::assertSame(self::crawler(5), $agents[array_key_last($agents)]);
    }

    /**
     * Under PHP-FPM every request builds its own core, so the record of an address's agents lives in
     * the client's PSR-16 store: one key per address, digests rather than agents, the hour counted
     * from the first.
     */
    public function testAnAddressesCrawlerAgentsOutliveTheCoreInTheClientsStore(): void
    {
        $store = new ArrayStore();
        $agents = [];
        $fresh = static function () use (&$agents, $store): Core {
            return self::core(new MwOptions(
                client: self::botsAddress($agents, store: $store),
                blockCondition: ['isBot' => true],
                allowBots: true,
                onMissingField: 'ignore',
            ));
        };
        $eval = static fn (int $n, string $ip = self::PEER): ?Lookup => $fresh()->evaluate(new Req(ip: $ip), self::crawler($n));
        $keys = static fn (): array => array_values(array_filter(
            array_keys($store->values),
            static fn (string $k): bool => str_starts_with($k, 'internetdata.agents.'),
        ));

        $until = 0;
        for ($n = 1; $n <= 4; $n++) {
            self::assertFalse($eval($n)?->blocked, "agent {$n}, from a core of its own");
            self::assertCount(1, $keys(), 'one key for the address');
            if ($n === 1) {
                self::assertEqualsWithDelta(time() + 3600, $store->values[$keys()[0]]['until'], 5, 'an hour from the first');
                // Half the hour has gone: the agents that follow must not start it over.
                $store->values[$keys()[0]]['until'] = $until = time() + 1800;
            }
        }
        self::assertSame($until, $store->values[$keys()[0]]['until'], 'an agent added leaves the hour as it was');
        $record = $store->values[$keys()[0]];
        self::assertCount(4, $record['agents']);
        foreach ($record['agents'] as $n => $digest) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $digest);
            self::assertStringNotContainsString(self::crawler($n + 1), json_encode($record, JSON_THROW_ON_ERROR));
        }

        $past = $eval(5);
        self::assertTrue($past?->blocked, 'a fifth agent, from a core that never saw the others, is past the bound');
        self::assertNull($past->result?->userAgent);
        self::assertNull($agents[array_key_last($agents)], 'and none was sent');
        self::assertFalse($eval(1)?->blocked, 'a known agent is sent again');
        self::assertSame($record, $store->values[$keys()[0]], 'neither touched the record');

        self::assertFalse($eval(5, '66.249.66.2')?->blocked, 'each address has its own record');
        self::assertCount(2, $keys());
        self::assertSame(self::crawler(5), $agents[array_key_last($agents)]);

        $store->values[$keys()[0]]['until'] = time() - 1;
        self::assertFalse($eval(5)?->blocked, 'a lapsed record remembers nothing');
        self::assertSame(self::crawler(5), $agents[array_key_last($agents)]);
        self::assertCount(1, $store->values[$keys()[0]]['agents']);
    }

    public function testAStoreThatFailsLeavesTheBoundToTheCore(): void
    {
        $store = new ArrayStore();
        $store->failing = true;
        $agents = [];
        $core = self::core(new MwOptions(
            client: self::botsAddress($agents, store: $store),
            blockCondition: ['isBot' => true],
            allowBots: true,
            onMissingField: 'ignore',
        ));
        for ($n = 1; $n <= 4; $n++) {
            self::assertFalse($core->evaluate(new Req(ip: self::PEER), self::crawler($n))?->blocked, "agent {$n}");
        }
        self::assertTrue($core->evaluate(new Req(ip: self::PEER), self::crawler(5))?->blocked, 'past the bound');
        self::assertNull($agents[array_key_last($agents)]);
    }

    /** @return array<string, array{0: bool}> */
    public static function recordHomes(): array
    {
        return ['in memory' => [false], 'in the client\'s store' => [true]];
    }

    /**
     * Only a public address is ever judged, so only one is remembered: a bogon is answered locally,
     * and a zoned address or other text is refused. A visitor writing a new one a request into a
     * header the selector trusts would otherwise make a new record each time.
     */
    #[DataProvider('recordHomes')]
    public function testNoAgentIsRememberedForAnythingButAPublicAddress(bool $stored): void
    {
        $store = $stored ? new ArrayStore() : null;
        $agents = [];
        $core = self::core(new MwOptions(
            client: self::botsAddress($agents, store: $store),
            ipSelector: self::selectors()->header('X-Client-IP'),
            blockCondition: ['isBot' => true],
            allowBots: true,
            onMissingField: 'ignore',
            onWarn: static function (string $m): void {
            },
        ));

        $notPublic = [
            '10.0.0.1', '127.0.0.1', '::1', 'fd00::7', 'fe80::1%eth0', self::PEER . '%eth0',
            '2606:4700:4700::1111%eth0', '2606:4700:4700::1111%' . str_repeat('z', 8000),
            'not an address', str_repeat('a', 8192),
        ];
        foreach ($notPublic as $ip) {
            $core->evaluate(new Req(['x-client-ip' => $ip]), self::crawler(1));
        }
        for ($n = 0; $n < 2000; $n++) {
            $core->evaluate(new Req(['x-client-ip' => str_pad("visitor {$n} ", 8192, 'x')]), self::crawler(1));
        }

        self::assertSame([], self::remembered($core, $store));
        self::assertSame([], array_values(array_filter($agents)), 'and no agent was sent');
    }

    /** Zones and other spellings of one public address neither add a record nor start its bound over. */
    #[DataProvider('recordHomes')]
    public function testOnePublicAddressKeepsOneRecordHoweverItIsWritten(bool $stored): void
    {
        $store = $stored ? new ArrayStore() : null;
        $agents = [];
        $core = self::core(new MwOptions(
            client: self::botsAddress($agents, store: $store),
            ipSelector: self::selectors()->header('X-Client-IP'),
            blockCondition: ['isBot' => true],
            allowBots: true,
            onMissingField: 'ignore',
        ));
        $eval = fn (string $ip, int $n): ?Lookup => $core->evaluate(new Req(['x-client-ip' => $ip]), self::crawler($n));

        for ($n = 1; $n <= 4; $n++) {
            $eval('2606:4700:4700::1111', $n);
        }
        $record = self::remembered($core, $store);
        self::assertCount(1, $record);

        foreach (['2606:4700:4700::1111%1', '2606:4700:4700::1111%2'] as $zoned) {
            $eval($zoned, 5);
            self::assertNull($agents[array_key_last($agents)] ?? null, $zoned);
        }
        self::assertTrue($eval('2606:4700:4700:0:0:0:0:1111', 5)?->blocked, 'another spelling is past the bound too');
        self::assertNull($agents[array_key_last($agents)]);
        self::assertSame($record, self::remembered($core, $store));

        $eval('::ffff:' . self::PEER, 1);
        $eval(self::PEER, 2);
        self::assertCount(2, self::remembered($core, $store), 'a mapped address is the IPv4 address it carries');
    }

    /** @return array<string, mixed> The crawler-agent records, wherever this core keeps them. */
    private static function remembered(Core $core, ?ArrayStore $store): array
    {
        if ($store === null) {
            return (new \ReflectionProperty(Core::class, 'agents'))->getValue($core);
        }
        return array_filter(
            $store->values,
            static fn (string $key): bool => str_starts_with($key, 'internetdata.agents.'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    // An answer to a lookup sent without the agent has no `userAgent`, just as on a plan that does
    // not include the verdict, so the lookup has to say which it was.
    #[DataProvider('recordHomes')]
    public function testAnAgentPastTheBoundIsSaidToBeWithheld(bool $stored): void
    {
        $store = $stored ? new ArrayStore() : null;
        $agents = [];
        $core = self::core(new MwOptions(client: self::botsAddress($agents, store: $store), allowBots: true));
        $said = [];
        for ($n = 1; $n <= 5; $n++) {
            $said[] = $core->evaluate(new Req(ip: self::PEER), self::crawler($n))?->agentWithheld;
        }

        self::assertSame([false, false, false, false, true], $said);
        self::assertNull($agents[array_key_last($agents)]);
        self::assertFalse($core->evaluate(new Req(ip: self::PEER), self::crawler(1))?->agentWithheld, 'a known agent is sent');
    }

    public function testANameCutOffTheAgentIsSaidToBeWithheld(): void
    {
        $agents = [];
        $core = self::core(new MwOptions(
            client: self::botsAddress($agents),
            blockCondition: ['isBot' => true],
            allowBots: true,
            onMissingField: 'ignore',
        ));

        $cut = $core->evaluate(new Req(ip: self::PEER), str_repeat('a', 1100) . ' Googlebot/2.1');
        self::assertTrue($cut?->agentWithheld);
        self::assertTrue($cut->blocked, 'no verdict came back, so nothing lets it through');
        self::assertSame([null], $agents);

        $kept = $core->evaluate(new Req(ip: self::PEER), 'Googlebot/2.1 ' . str_repeat('a', 1100));
        self::assertFalse($kept?->agentWithheld, 'cut, but its name is sent');
        self::assertSame(1024, strlen((string) $agents[1]));
    }

    public function testAFailedLookupStillSaysItsAgentWasWithheld(): void
    {
        $stub = new Stub(Stub::lookups([self::PUBLIC_IP => ['status' => 500, 'body' => ['rc' => 'ERROR']]]));
        $core = self::core(new MwOptions(
            client: self::client($stub),
            allowBots: true,
            onWarn: static function (string $m): void {
            },
        ));

        $lookup = $core->evaluate(new Req(), str_repeat('a', 1100) . ' Googlebot/2.1');

        self::assertNotNull($lookup?->error);
        self::assertTrue($lookup->agentWithheld);
    }

    public function testNothingIsSaidToBeWithheldWhereThereWasNothingToSend(): void
    {
        $agents = [];
        $on = self::core(new MwOptions(client: self::botsAddress($agents), allowBots: true));
        $off = self::core(new MwOptions(client: self::botsAddress($agents)));
        $cut = str_repeat('a', 1100) . ' Googlebot/2.1';

        foreach ([
            'a browser' => [$on, self::PEER, self::CHROME],
            'a long browser agent' => [$on, self::PEER, self::CHROME . str_repeat('a', 1100)],
            'no agent' => [$on, self::PEER, null],
            'a private address' => [$on, '10.0.0.1', $cut],
            'a private address, a short agent' => [$on, '10.0.0.1', self::crawler(1)],
            'allowBots off' => [$off, self::PEER, $cut],
            'allowBots off, a short agent' => [$off, self::PEER, self::crawler(1)],
        ] as $why => [$core, $ip, $agent]) {
            self::assertFalse($core->evaluate(new Req(ip: $ip), $agent)?->agentWithheld, $why);
        }
    }

    public function testPastTheBoundAnAddressItsOperatorVouchesForStillPasses(): void
    {
        $agents = [];
        $core = self::core(new MwOptions(
            client: self::botsAddress($agents, ['bot' => ['verified' => true]]),
            blockCondition: ['isBot' => true],
            allowBots: true,
            onMissingField: 'ignore',
        ));
        for ($n = 1; $n <= 5; $n++) {
            self::assertFalse($core->evaluate(new Req(ip: self::PEER), self::crawler($n))?->blocked, "agent {$n}");
        }
        self::assertNull($agents[array_key_last($agents)]);
        self::assertTrue(
            $core->evaluate(new Req(ip: self::PEER), self::CHROME)?->blocked,
            'a browser on that address is judged as the condition says',
        );
    }

    public function testAConditionOnTheVerdictIsNoPlanGapForARequestThatSentNoAgent(): void
    {
        $forged = ['userAgent' => ['verdict' => 'spoofed']];
        foreach ([self::CHROME, null] as $header) {
            $warnings = [];
            $agents = [];
            $lookup = self::core(new MwOptions(
                client: self::botsAddress($agents, verdict: 'spoofed'),
                blockCondition: $forged,
                allowBots: true,
                onMissingField: 'throw',
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ))->evaluate(new Req(ip: self::PEER), $header);
            self::assertFalse($lookup?->blocked, var_export($header, true));
            self::assertSame([null], $agents);
            self::assertSame([], $warnings);
        }

        $agents = [];
        $core = self::core(new MwOptions(
            client: self::botsAddress($agents, verdict: 'spoofed'),
            blockCondition: $forged,
            allowBots: true,
            onMissingField: 'throw',
        ));
        for ($n = 1; $n <= 4; $n++) {
            $core->evaluate(new Req(ip: self::PEER), self::crawler($n));
        }
        self::assertFalse(
            $core->evaluate(new Req(ip: self::PEER), self::crawler(5))?->blocked,
            'past the bound, no gap either',
        );

        $warned = [];
        $stub = [];
        self::core(new MwOptions(
            client: self::botsAddress($stub, verdict: 'spoofed'),
            blockCondition: $forged,
            onWarn: function (string $m) use (&$warned): void {
                $warned[] = $m;
            },
        ))->evaluate(new Req(ip: self::PEER));
        self::assertCount(1, $warned, 'off, a condition on the verdict can never match, and says so');
    }

    // A bogon peer, local development behind no proxy, is answered locally in the widest shape and
    // carries no verdict, and that is no plan gap: onMissingField 'throw' failed a crawler's request there.
    public function testABogonPeerWithACrawlerAgentIsNoPlanGap(): void
    {
        $forged = ['userAgent' => ['verdict' => 'spoofed']];
        foreach (['127.0.0.1', '10.0.0.1', '::1'] as $peer) {
            foreach (['throw', 'warn'] as $action) {
                $label = "{$peer}, {$action}";
                $agents = [];
                $warnings = [];
                $lookup = self::core(new MwOptions(
                    client: self::botsAddress($agents, verdict: 'spoofed'),
                    blockCondition: $forged,
                    allowBots: true,
                    onMissingField: $action,
                    onWarn: function (string $m) use (&$warnings): void {
                        $warnings[] = $m;
                    },
                ))->evaluate(new Req(ip: $peer), self::GOOGLEBOT);

                self::assertTrue($lookup?->result?->isBogon, $label);
                self::assertFalse($lookup->blocked, $label);
                self::assertSame([], $agents, "{$label}: a bogon reached the origin");
                self::assertSame([], Condition::missingMembers($forged, $lookup->result), $label);
                foreach ($warnings as $message) {
                    self::assertStringNotContainsString('does not include', $message, $label);
                }
            }
        }
    }

    public function testABogonPeerIsAnsweredLocallyAndLetsNothingThrough(): void
    {
        $warnings = [];
        $stub = self::serving(self::judged('verified'));
        $lookup = self::core(new MwOptions(
            client: self::client($stub),
            ipSelector: fn (Req $r): string => '10.0.0.1',
            blockCondition: ['isBogon' => true],
            allowBots: true,
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ))->evaluate(new Req(), self::GOOGLEBOT);

        self::assertSame([], $stub->calls);
        self::assertTrue($lookup?->blocked);
        self::assertCount(1, $warnings, 'the private-address warning alone');
    }

    public function testATermOnTheRawAnswerMatchesNoneOfItsValues(): void
    {
        $stub = new Stub(Stub::lookups([self::PUBLIC_IP => Stub::ok(Stub::answer(self::PUBLIC_IP, ['is_tor' => true]))]));
        $core = self::core(new MwOptions(
            client: self::client($stub),
            blockCondition: ['raw' => true],
            onMissingField: 'ignore',
        ));

        self::assertFalse($core->evaluate(new Req())?->blocked);
    }
}

/** The least a framework can offer, so the core is exercised without one. */
final class Req
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly array $headers = [],
        public readonly string $ip = '146.70.116.130',
    ) {
    }
}
