<?php

declare(strict_types=1);

namespace InternetData\Middleware;

use Psr\SimpleCache\CacheInterface;
use InternetData\Bogon;
use InternetData\Client;
use InternetData\ErrorKind;
use InternetData\InternetDataException;
use InternetData\Options as ClientOptions;
use InternetData\Result;

/**
 * The framework-agnostic half of a web middleware: resolve a client address, classify
 * it, and decide whether the condition matched.
 *
 * An adapter - internetdata/laravel, internetdata/symfony - keeps only the parts that
 * are genuinely framework-shaped and shares everything here, so the shared conformance
 * corpus is asserted once for PHP rather than once per framework.
 */
final class Core
{
    /** The most crawler agents one address is looked up with while it is remembered. */
    public const MAX_AGENTS_PER_ADDRESS = 4;

    /** How long an address's crawler agents are remembered, from its first: the client's default cache TTL. */
    private const AGENTS_TTL_SECONDS = 3600;
    /** The key prefix of an address's record in the client's PSR-16 store; a key holds at most 64 characters. */
    private const AGENTS_KEY = 'internetdata.agents.';
    private const AGENTS_MAX_ADDRESSES = 10_000;
    private const AGENTS_MAX_BYTES = 4_000_000;
    /** The most bytes of an agent the API reads, and so the most that is sent. */
    private const AGENT_BYTES = 1024;
    /** Longer than any address with its brackets, zone and port: a visitor can write megabytes. */
    private const PORTED_BYTES = 128;
    /** How often each line about a failed lookup is logged, in seconds. */
    private const LOG_SECONDS = 60;
    /** The keys of the last line of each kind in the client's PSR-16 store: each is a clock of its own. */
    private const QUOTA_KEY = 'internetdata.quota';
    private const REFUSED_KEY = 'internetdata.refused_key';
    private const FAILED_KEY = 'internetdata.failed';
    /** How long a warning is held in the client's PSR-16 store, once said: an hour. */
    private const WARN_TTL_SECONDS = 3600;
    /** The key prefix of a warning in the client's PSR-16 store: 40 hex of its kind's digest follow, inside 64 characters. */
    private const WARN_KEY = 'internetdata.warned.';
    /**
     * The kind of the warning about a non-public client address. Its message names the address, which a
     * visitor can write into a header the selector trusts, so it is held once whatever the address.
     */
    private const NON_PUBLIC_ADDRESS_WARNING = 'non_public_address';

    private readonly Client $client;
    /** The options given, less the key and base URL, which only the client needs. */
    private readonly Options $options;
    /** @var callable(mixed): ?string */
    private readonly mixed $selector;
    /**
     * The kinds of warning this instance has given, each once. The first check, and the only one where
     * the client has no PSR-16 store or the store failed: under PHP-FPM, mod_php and the built-in server
     * this instance lives for one request, so the store holds the warnings across requests.
     *
     * @var array<string, true>
     */
    private array $warned = [];
    /**
     * The crawler agents each address was looked up with, least recently used first. Kept here
     * only where the client has no PSR-16 store, or the store failed: under PHP-FPM, mod_php and
     * the built-in server this instance lives for one request, so the store holds the record.
     *
     * @var array<string, array{0: float, 1: list<string>}> Address => [expiry, agents]
     */
    private array $agents = [];
    private int $agentBytes = 0;
    /** @var array<string, float> When each line was last logged, as `microtime(true)` reads, by its key. */
    private array $loggedAt = [];

    /**
     * @param callable(mixed): ?string $defaultIpSelector
     * @throws \InvalidArgumentException An option cannot be used, such as a `baseUrl` no request can be sent to.
     */
    public function __construct(
        #[\SensitiveParameter] Options $options,
        callable $defaultIpSelector,
    ) {
        // Kept without them, so no dump of this core shows either.
        $this->options = new Options(...array_merge(get_object_vars($options), ['apiKey' => null, 'baseUrl' => null]));
        Condition::validate($options->blockCondition);
        // One that cannot be called fails the request that calls it, so it is refused here.
        $calls = [
            'skip' => $options->skip,
            'ipSelector' => $options->ipSelector,
            'onWarn' => $options->onWarn,
            'onError' => $options->onError,
        ];
        foreach ($calls as $name => $given) {
            if ($given !== null && !is_callable($given)) {
                throw new \InvalidArgumentException(
                    "internetdata: {$name} must be callable, got " . get_debug_type($given)
                );
            }
        }
        $this->selector = $options->ipSelector ?? $defaultIpSelector;
        $this->client = $options->client ?? new Client(new ClientOptions(
            apiKey: $options->apiKey(),
            baseUrl: $options->baseUrl() ?? Client::DEFAULT_BASE_URL,
            retries: $options->retries,
            timeout: $options->timeout,
            cacheStore: $options->cacheStore,
        ));
        // An unset environment variable reads as no key, and the middleware still works, on the
        // small quota this server's address has. Said once, and under PHP-FPM once an hour.
        if ($options->client === null && trim($options->apiKey() ?? '') === '') {
            $this->warn(
                'no API key is set, so addresses are looked up on the small quota this server\'s own '
                . 'address has, with the basic fields alone. Pass apiKey, or a client of your own: '
                . 'https://app.internetdata.io'
            );
        }
    }

    /** Whether a condition was configured at all. */
    public function blocking(): bool
    {
        return $this->options->blockCondition !== null;
    }

    /**
     * Classify one request. Answers null when `skip` claimed it.
     *
     * A failed LOOKUP is not thrown: it lands on `Lookup::$error` and the request is
     * let through, or refused under `failClosed`, with nothing attached. A key past its quota
     * (`quota_exceeded`: a `429` with no answer, or an answer carrying `capReached`, none does today,
     * as the error's `result`) and a key the API refuses (`unauthorized`, `forbidden`) are each logged
     * as an error through `onError`, and a failure that passes by itself (`network`, `server_error`,
     * `rate_limited`) as a warning through `onWarn`, each at most once a minute. A `404` is an error too,
     * beside the refused key's: the API answers no address with one, so the base URL is wrong, unless the
     * address carried a zone, which the visitor may have written. What CAN throw
     * is a misconfiguration - a condition naming a member the plan does not serve, with
     * `onMissingField` set to throw.
     *
     * @param ?string $userAgent The request's own `User-Agent` header, sent with the
     *     lookup when `allowBots` is on and it names a crawler; any other, null or
     *     empty sends none. Only its first 1,024 bytes are sent. Where a crawler's
     *     agent is kept off the lookup, `Lookup::$agentWithheld` says so.
     */
    public function evaluate(mixed $request, ?string $userAgent = null): ?Lookup
    {
        if ($this->options->skip !== null && ($this->options->skip)($request) === true) {
            return null;
        }
        $address = $this->selector instanceof WarningSelector
            ? ($this->selector)($request, $this->warn(...))
            : ($this->selector)($request);
        $ip = self::withoutPort(trim($address ?? ''));
        if ($ip === '') {
            $this->warn(
                'could not resolve a client address from this request; pass an ipSelector '
                . 'that knows where yours comes from'
            );
            return new Lookup(
                blocked: $this->options->failClosed,
                error: new InternetDataException(
                    ErrorKind::BadRequest,
                    'no client address on the request'
                ),
            );
        }
        if (Bogon::isBogon($ip)) {
            // Expected in local development. Anywhere else it means a proxy sits in
            // front and its own address is what reached us. Named without its zone, which
            // may be any text: a visitor would be writing into the log.
            $named = Bogon::unzoned($ip);
            $this->warn(
                "resolved the client address as {$named}, which is not a public address. If "
                . 'this application runs behind a proxy or load balancer, configure its '
                . "trusted-proxy setting or pass an ipSelector that reads your edge's header.",
                self::NON_PUBLIC_ADDRESS_WARNING,
            );
        }

        $claim = $this->options->allowBots ? $this->claim($ip, $userAgent) : null;
        // A crawler's agent this lookup goes without: past the bound, or cut before the name.
        $withheld = $claim === '' || ($this->options->allowBots
            && self::nameCutOff($userAgent) && self::publicAddress($ip) !== null);
        $agent = $claim ?? '';
        try {
            $result = $this->client->lookup($ip, $agent === '' ? [] : ['userAgent' => $agent]);
        } catch (InternetDataException $error) {
            $this->reportFailure($error, $ip);
            return new Lookup(
                blocked: $this->options->failClosed,
                ip: $ip,
                error: $error,
                agentWithheld: $withheld,
            );
        }
        // A bogon is answered locally, so it judges no agent and is no plan gap.
        if ($agent !== '' && $result->userAgent === null && !$result->isBogon) {
            $this->reportUnjudged();
        }
        return $this->decide($ip, $result, $claim, $withheld);
    }

    /**
     * Whether a `User-Agent` names a crawler, the only kind of agent whose verdict can be
     * `verified` or `spoofed`. It errs toward a match, which costs a lookup.
     */
    public static function namesCrawler(string $agent): bool
    {
        $lower = strtr($agent, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
        foreach (Crawlers::TERMS as $term) {
            if (str_contains($lower, $term)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param ?string $claim What the request's agent came to: null when it names no crawler
     *     or its address is not public, '' when its address is past the bound, else the agent
     *     the lookup sent.
     * @param bool $withheld Whether a crawler's agent was kept off the lookup.
     */
    private function decide(string $ip, Result $result, ?string $claim, bool $withheld): Lookup
    {
        $condition = $this->options->blockCondition;
        if ($condition === null) {
            return new Lookup(blocked: false, ip: $ip, result: $result, agentWithheld: $withheld);
        }
        // A request that sent no agent has no verdict to lack, whatever the plan serves.
        $this->reportMissing($condition, $result, $this->options->allowBots && ($claim ?? '') === '');
        // A crawler its operator vouches for is let through whatever else matched.
        // Past the bound no agent was sent, so only the operator's own vouching counts.
        $verified = $claim !== null && ($claim === ''
            ? $result->bot?->verified === true
            : $result->userAgent?->verdict === 'verified');
        return new Lookup(
            blocked: !$verified && Condition::matches($condition, $result),
            ip: $ip,
            result: $result,
            agentWithheld: $withheld,
        );
    }

    /**
     * What this request's agent comes to: null when it names no crawler or its address is not
     * public, '' when its address already sent the bound's worth of others, else the agent, now
     * remembered.
     */
    private function claim(string $ip, ?string $header): ?string
    {
        $header = $header === null ? '' : self::head($header);
        if ($header === '' || !self::namesCrawler($header)) {
            return null;
        }
        // Only a public address is judged, so only one is remembered, under its canonical text:
        // a bogon is answered here, and a zoned address or other text is refused. A visitor
        // writing a new one a request would otherwise make a new record each time.
        $ip = self::publicAddress($ip);
        if ($ip === null) {
            return null;
        }
        $store = $this->client->cacheStore();
        if ($store !== null) {
            try {
                return self::claimInStore($store, $ip, $header);
            } catch (\Throwable) {
                // A store that fails is no reason to fail the request: this instance's record stands in.
            }
        }
        $now = microtime(true);
        $expires = $now + self::AGENTS_TTL_SECONDS;
        $known = [];
        if (isset($this->agents[$ip])) {
            [$until, $list] = $this->agents[$ip];
            $this->agentBytes -= self::weigh($list);
            unset($this->agents[$ip]);
            if ($until > $now) {
                [$expires, $known] = [$until, $list];
            }
        }
        $claim = $header;
        if (!in_array($header, $known, true)) {
            if (count($known) >= self::MAX_AGENTS_PER_ADDRESS) {
                $claim = '';
            } else {
                $known[] = $header;
            }
        }
        $this->remember($ip, $expires, $known);
        return $claim;
    }

    /**
     * An address without the port and brackets a proxy may write round it, and anything else as
     * given. A bare IPv6 address has colons of its own, so it is never cut.
     */
    private static function withoutPort(string $ip): string
    {
        if (strlen($ip) > self::PORTED_BYTES
            || preg_match('/\A(?:\[([^\]]*)\](?::[0-9]{1,5})?|([0-9.]+):[0-9]{1,5})\z/', $ip, $m) !== 1) {
            return $ip;
        }
        [$bare, $family] = isset($m[2]) ? [$m[2], FILTER_FLAG_IPV4] : [$m[1], FILTER_FLAG_IPV6];
        return filter_var(Bogon::unzoned($bare), FILTER_VALIDATE_IP, $family) === false ? $ip : Bogon::unmapped($bare);
    }

    /** A public address's canonical text, or null: only a public address is ever judged. */
    private static function publicAddress(string $ip): ?string
    {
        $ip = Bogon::canonical($ip);
        return filter_var($ip, FILTER_VALIDATE_IP) === false || Bogon::isBogon($ip) ? null : $ip;
    }

    /** Whether the cut took the crawler's name out of an agent, which then goes unsent. */
    private static function nameCutOff(?string $agent): bool
    {
        return $agent !== null && strlen($agent) > self::AGENT_BYTES
            && !self::namesCrawler(self::head($agent)) && self::namesCrawler($agent);
    }

    /**
     * The first 1,024 bytes of an agent, which is all the API reads, cut between two characters. The
     * agent travels in the URL, where one much longer fails the lookup, and the request would pass.
     */
    private static function head(string $agent): string
    {
        if (strlen($agent) <= self::AGENT_BYTES) {
            return $agent;
        }
        $end = self::AGENT_BYTES;
        // A byte 10xxxxxx continues a character, which is four bytes at most.
        while ($end > self::AGENT_BYTES - 3 && (ord($agent[$end]) & 0xC0) === 0x80) {
            $end--;
        }
        return substr($agent, 0, $end);
    }

    /**
     * The same claim, with the address's record in the client's PSR-16 store: one key per address
     * holding the digests of its agents and the time they lapse, an hour after the first. An agent
     * added keeps that time, so the key is written with what is left of the hour. PSR-16 has no
     * compare-and-set, so two requests racing for the last place can both take it.
     *
     * @throws \Throwable When the store fails.
     */
    private static function claimInStore(CacheInterface $store, string $ip, string $header): string
    {
        $key = self::AGENTS_KEY . substr(hash('sha256', $ip), 0, 40);
        $digest = substr(hash('sha256', $header), 0, 32);
        $now = time();
        $until = $now + self::AGENTS_TTL_SECONDS;
        $known = [];
        $record = $store->get($key);
        if (is_array($record) && is_int($record['until'] ?? null) && $record['until'] > $now
            && is_array($record['agents'] ?? null)) {
            $until = $record['until'];
            $known = array_values(array_filter($record['agents'], 'is_string'));
        }
        if (in_array($digest, $known, true)) {
            return $header;
        }
        if (count($known) >= self::MAX_AGENTS_PER_ADDRESS) {
            return '';
        }
        $known[] = $digest;
        if (!$store->set($key, ['until' => $until, 'agents' => $known], $until - $now)) {
            throw new \RuntimeException('the store did not keep the record');
        }
        return $header;
    }

    /** @param list<string> $agents */
    private function remember(string $ip, float $expires, array $agents): void
    {
        $weight = self::weigh($agents);
        if ($weight > self::AGENTS_MAX_BYTES) {
            return;
        }
        $this->agents[$ip] = [$expires, $agents];
        $this->agentBytes += $weight;
        while (count($this->agents) > self::AGENTS_MAX_ADDRESSES || $this->agentBytes > self::AGENTS_MAX_BYTES) {
            $oldest = array_key_first($this->agents);
            $this->agentBytes -= self::weigh($this->agents[$oldest][1]);
            unset($this->agents[$oldest]);
        }
    }

    /** @param list<string> $agents */
    private static function weigh(array $agents): int
    {
        return array_sum(array_map('strlen', $agents)) ?: 1;
    }

    /**
     * Says why a lookup failed, where someone should hear of it: a site that fails open hears of it
     * nowhere else. A spent quota and a refused key are errors, a failure that passes by itself is a
     * warning, each at most once a minute. Where the client has a PSR-16 store the minute is shared
     * by every instance of this core, since under PHP-FPM one lives for a request. A `bad_request`
     * is said nowhere, since a visitor can cause one, but for a `404`: the API answers no address with
     * one, so the base URL names no lookup API and nobody is being checked. A zoned address is sent with
     * its zone, text a visitor may write, and a gateway may answer that path 404, so it says nothing.
     */
    private function reportFailure(InternetDataException $error, string $ip): void
    {
        $refused = $this->options->failClosed;
        $outcome = $refused ? 'refused' : 'let through';
        $kind = $error->kind->value;
        match ($error->kind) {
            ErrorKind::QuotaExceeded => $this->logError(self::QUOTA_KEY, sprintf(
                'a lookup failed with quota_exceeded, and the request is %s: %s',
                $refused ? 'refused (failClosed)' : 'let through with nothing attached',
                $error->getMessage(),
            )),
            ErrorKind::Unauthorized, ErrorKind::Forbidden => $this->logError(
                self::REFUSED_KEY,
                "a lookup raised {$kind}: the API refused this API key, so requests are not being "
                . "checked. This one was {$outcome}, with nothing attached. Set a key that works "
                . '(logged at most once a minute).',
            ),
            ErrorKind::Network, ErrorKind::ServerError, ErrorKind::RateLimited => $this->logWarning(
                self::FAILED_KEY,
                "a lookup raised {$kind}, so this request was {$outcome} without being checked "
                . '(logged at most once a minute).',
            ),
            // The API answers no address with a 404, so this one says where the lookups are going.
            ErrorKind::BadRequest => $error->status === 404 && !str_contains($ip, '%') ? $this->logError(
                self::REFUSED_KEY,
                "a lookup raised {$kind}: the base URL answered 404, which the API never does for an address, "
                . "so requests are not being checked. This one was {$outcome}, with nothing attached. Check "
                . 'the base URL (logged at most once a minute).',
            ) : null,
            default => null,
        };
    }

    private function logError(string $key, string $message): void
    {
        if (!$this->due($key)) {
            return;
        }
        if ($this->options->onError !== null) {
            ($this->options->onError)($message);
            return;
        }
        error_log("[internetdata] error: {$message}");
    }

    // Past `warn`'s once: a failure is not a misconfiguration, and it comes back.
    private function logWarning(string $key, string $message): void
    {
        if ($this->due($key)) {
            $this->say($message);
        }
    }

    private function say(string $message): void
    {
        if ($this->options->onWarn !== null) {
            ($this->options->onWarn)($message);
            return;
        }
        error_log("[internetdata] {$message}");
    }

    /** Whether the line kept under `$key` is due: a minute has passed since the last. */
    private function due(string $key): bool
    {
        $now = microtime(true);
        if (isset($this->loggedAt[$key]) && $now - $this->loggedAt[$key] < self::LOG_SECONDS) {
            return false;
        }
        $this->loggedAt[$key] = $now;
        return $this->claimSlot($key, self::LOG_SECONDS) !== false;
    }

    // A served answer without `user_agent` judged nothing, so allowBots can let no
    // crawler through: only an answer on a paid plan that includes it carries the verdict.
    private function reportUnjudged(): void
    {
        $this->reportGap(
            'allowBots sent the request\'s User-Agent, but the answer carried no user_agent '
            . 'verdict, which your plan does not include, so no verified crawler is let through. '
            . 'Only an answer on a paid plan that includes it carries it.'
        );
    }

    /**
     * @param array<mixed> $condition
     * @param bool $unsent Whether this request sent no agent, so its answer cannot carry `userAgent`.
     */
    private function reportMissing(array $condition, Result $result, bool $unsent): void
    {
        if ($this->options->onMissingField === 'ignore') {
            return;
        }
        $missing = Condition::missingMembers($condition, $result);
        if ($unsent) {
            $missing = array_values(array_diff($missing, ['userAgent']));
        }
        if ($missing === []) {
            return;
        }
        $message = 'blockCondition names ' . implode(', ', $missing) . ', which your plan does '
            . 'not include, so those terms can never match. An absent member means "not in your '
            . 'plan", not "checked, and no".';
        if (in_array('userAgent', $missing, true) && !$this->options->allowBots) {
            $message .= ' userAgent is answered only when allowBots sends the request\'s User-Agent.';
        }
        $this->reportGap($message);
    }

    /** Warns, throws or keeps quiet about a member the answer lacks, as `onMissingField` says. */
    private function reportGap(string $message): void
    {
        if ($this->options->onMissingField === 'ignore') {
            return;
        }
        if ($this->options->onMissingField === 'throw') {
            throw new \RuntimeException("internetdata: {$message}");
        }
        $this->warn($message);
    }

    // A misconfiguration is the same on every request, so saying so once is a warning
    // and saying so a million times is an outage of its own. Once per instance first, then once
    // an hour across requests where the client's PSR-16 store holds it, since a request builds
    // its own instance. A message is its own kind, unless it names what a visitor wrote.
    private function warn(string $message, ?string $kind = null): void
    {
        $kind ??= $message;
        if (isset($this->warned[$kind])) {
            return;
        }
        $this->warned[$kind] = true;
        if ($this->claimSlot(self::WARN_KEY . substr(hash('sha256', $kind), 0, 40), self::WARN_TTL_SECONDS) === false) {
            return;
        }
        $this->say($message);
    }

    /**
     * Takes a key in the client's PSR-16 store for `$ttl` seconds, so one request in that time says
     * something and the rest, in any instance sharing the store, do not. PSR-16 has no compare-and-set,
     * so two requests racing for a free key can both take it.
     *
     * @return ?bool True when this call took the key, false when it was held already, null when the
     *     client has no store, the store failed or it kept nothing: the caller's own instance decides.
     */
    private function claimSlot(string $key, int $ttl): ?bool
    {
        $store = $this->client->cacheStore();
        if ($store === null) {
            return null;
        }
        try {
            if ($store->get($key) !== null) {
                return false;
            }
            return $store->set($key, 1, $ttl) ? true : null;
        } catch (\Throwable) {
            // A store that fails is no reason to fail the request or keep a message back.
            return null;
        }
    }
}
