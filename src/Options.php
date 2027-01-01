<?php

declare(strict_types=1);

namespace InternetData;

use GuzzleHttp\ClientInterface;
use InvalidArgumentException;
use JsonSerializable;
use Psr\SimpleCache\CacheInterface;

/**
 * How a client behaves. Build one with named arguments and pass only what you
 * want to change: `new Options(apiKey: $key, concurrency: 32)`.
 */
final class Options implements JsonSerializable
{
    /** The longest TTL, in seconds, a store can be told: well inside the ~9.2e18 an int holds. */
    private const TTL_CEILING = 9e15;

    private readonly \SensitiveParameterValue $apiKey;
    private readonly \SensitiveParameterValue $baseUrl;

    public function __construct(
        /**
         * Your API key: create a free one in the console. A batch needs a key on a paid
         * plan. A database download needs a key carrying the `db.download` scope.
         */
        #[\SensitiveParameter]
        ?string $apiKey = null,
        /**
         * Where the API is. `new Client` refuses one no request can be sent to, and one with an `@`
         * past its host, its path included: percent-encode a `/`, `?` or `#` in a password, and write
         * any other `@` as `%40`. Also encode backslashes (`%5C`) and control characters in a login.
         */
        #[\SensitiveParameter]
        string $baseUrl = Client::DEFAULT_BASE_URL,
        /** Retry attempts for a transient failure. */
        public readonly int $retries = 2,
        /**
         * Seconds one API call may take before it is abandoned, per attempt.
         *
         * **It never bounds a database transfer as a whole**: this is the right
         * limit for a lookup and the wrong one for a body that reaches
         * gigabytes. Waiting for storage to start answering is bounded by it on
         * Guzzle 8, unless you pass an `httpClient` of your own or replaced
         * Guzzle's default handler. On Guzzle 7 it is not, and PHP's
         * `default_socket_timeout` (60 seconds by default) ends the wait for
         * storage that never answers. With `allow_url_fopen` off, it bounds only
         * the connect.
         */
        public readonly float $timeout = 30.0,
        /**
         * Override the HTTP implementation, mostly for tests.
         *
         * Guzzle rather than PSR-18 because batch lookups need promises, and
         * PSR-18 has no asynchronous half.
         */
        public readonly ?ClientInterface $httpClient = null,
        /** Pass false to disable caching. */
        public readonly bool $cache = true,
        /** Maximum number of addresses held. */
        public readonly int $cacheMaxSize = 10_000,
        /**
         * How long an answer stays fresh, in seconds. An answer marked `capReached`
         * stays a minute at most.
         */
        public readonly float $cacheTtlSeconds = 3600.0,
        /** Concurrent batch requests - chunks of up to 1000 addresses - during a batch. */
        public readonly int $concurrency = 8,
        /**
         * A PSR-16 cache to keep answers in instead of this client's memory, such
         * as your framework's. Under PHP-FPM or mod_php a client lasts one request,
         * and so does a cache of its own.
         *
         * Entries are keyed by a hash of the API key, the base URL and the address,
         * so two keys never share an answer, and live `cacheTtlSeconds`; the
         * store's own eviction takes the place of `cacheMaxSize`. A store that
         * fails is a miss, never a failed lookup.
         */
        public readonly ?CacheInterface $cacheStore = null,
    ) {
        $this->apiKey = new \SensitiveParameterValue($apiKey);
        $this->baseUrl = new \SensitiveParameterValue($baseUrl);
        if ($cacheMaxSize < 1) {
            throw new InvalidArgumentException('cacheMaxSize must be at least 1; pass cache: false to disable');
        }
        if ($cacheStore !== null && !$cache) {
            throw new InvalidArgumentException('cacheStore needs cache: true; leave it out to cache nothing');
        }
        // NaN fails every comparison, so `<= 0` let it through and entries never expired; infinity
        // did the same in memory but read as 1 s in a store, as did anything past an int's seconds.
        if (!is_finite($cacheTtlSeconds) || $cacheTtlSeconds <= 0 || $cacheTtlSeconds > self::TTL_CEILING) {
            throw new InvalidArgumentException('cacheTtlSeconds must be positive and finite, up to 9e15 seconds');
        }
        if ($concurrency < 1) {
            throw new InvalidArgumentException('concurrency must be at least 1');
        }
        if ($retries < 0) {
            throw new InvalidArgumentException('retries cannot be negative');
        }
        // Guzzle refuses such a header, so every call failed with its raw
        // InvalidArgumentException and nothing sent (2.5.1, measured 2026-10-10).
        if ($apiKey !== null && preg_match('/[\x00-\x1F\x7F]/', trim($apiKey)) === 1) {
            throw new InvalidArgumentException('apiKey must not contain a control character');
        }
        CallOptions::assertTimeout($timeout);
    }

    public function apiKey(): ?string
    {
        return $this->apiKey->getValue();
    }

    public function baseUrl(): string
    {
        return $this->baseUrl->getValue();
    }

    /**
     * What `var_dump` and `print_r` show: neither the key nor a login in the base URL.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), [
            'apiKey' => $this->apiKey() === null ? null : '(hidden)',
            'baseUrl' => Errors::shownBase($this->baseUrl()),
        ]);
    }

    /**
     * What `json_encode` writes, a log's context included: the same as a dump.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
}
