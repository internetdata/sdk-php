# [<img src="https://s3.internetdata.io/internetdata-public/brand/mark.svg" alt="InternetData" height="28"/>](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php) InternetData PHP Client Library

[![Packagist](https://img.shields.io/packagist/v/internetdata/internetdata.svg)](https://packagist.org/packages/internetdata/internetdata)
[![license](https://img.shields.io/packagist/l/internetdata/internetdata.svg)](LICENSE)

The official PHP client library for the [InternetData](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php) API.

Look up an IP address, an AS or a domain. You can also download the databases your organization is licensed for and fetch their checksums separately.

## Getting Started

```bash
composer require internetdata/internetdata
```

Requires PHP 8.3 or newer. Everything is typed, and the fields a plan leaves out are nullable so an absent answer never reads as a false one.

## Usage

**Start with a free API key**, no card needed: create one in the [console](https://app.internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php) and pass it in. A free key answers the basics on its organization's quota: the Tor, relay and anycast flags, the hostname, `location` to the country and `asn` without its `type`, an AS's registry row, and a domain's registration and record-type flags. Past the quota, each lookup raises `quota_exceeded` until the quota resets. A paid plan answers more, the company and its abuse contact, the VPN and proxy flags, the city, WHOIS, the services and a domain's records among them, at the volume you need ([pricing](https://internetdata.io/pricing?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php)).

```php
use InternetData\Client;
use InternetData\Options;

$client = new Client(new Options(apiKey: getenv('INTERNETDATA_API_KEY') ?: null));

$result = $client->lookup('146.70.116.130');
echo $result->location->country;   // AT
echo $result->asn->name;           // M247 Europe SRL
```

### On a paid plan

A paid plan answers more: the address's company and abuse contact, the VPN, proxy, hosting, CDN, bot, carrier, satellite and service flags as well, the detail behind each flag, the AS's type, the city, both Whois records and how many domains an address hosts, each on a plan that includes it. The same call then carries them:

```php
$result = $client->lookup('146.70.116.130');
$result->company?->name;       // 'M247 LTD Vienna Infrastructure', on a paid plan that includes it
$result->abuse?->email;        // 'abuse@m247.ro', on a paid plan that includes it
$result->isVpn;                // true, on a paid plan
$result->vpn->providerName;    // 'Mullvad', on a paid plan
$result->location->city;       // 'Vienna', on a paid plan
$result->bot->agents;          // ['Googlebot'] for a crawler's address, on a paid plan that includes it
```

`isIspproxy` and `ispproxy` are paid members too, absent on a plan that does not include them: an ISP proxy, a proxy server in a datacenter on address space an internet service provider registers or announces, so you can treat it apart from a datacenter proxy. `ispproxy` names the `provider`, the `firstSeen` and `lastSeen` days and a `confidence` of `high`, `medium` or `low`.

On `resproxy` and `mobproxy`, `match` says how the address matched: `address`, this address itself, or `block`, another address in its IPv6 /64, where the rest of the row is the /64's over 7 days.

`isPlace` is a paid flag, on a paid plan: the address's range serves a place, such as an airport, a hotel or a campus, and it is `null` on a plan without it. `place` is its row, on a paid plan that includes it: the `category`, `name`, `brand`, `city`, `region`, `country`, `iata` and `confidence`, and the place's `latitude` and `longitude`, with `coordPrecision` saying what they point at: the place, its street address, or the center of its postal code or city. A point the answer does not carry reads `null`, never `0.0`.

### An AS or a domain

```php
$as = $client->lookupAsn(9009);
echo $as->name;          // M247 Europe SRL
echo $as->allocated;     // 2005-06-06
$as->prefixes;           // what it announces, on a paid plan

$domain = $client->lookupDomain('example.com');
$domain->isRegistered;   // true
$domain->hasMx;          // whether it has MX records
$domain->dns->mx;        // the records themselves, on a paid plan
$domain->web->title;     // its home page's title, on a paid plan that includes it
```

A paid plan also adds, by its tier, the network behind each of its addresses (`hosting`), the other domains on its first IPv4 address (`reverseIp`), the domains using it as their nameserver or mail server (`reverseNs`, `reverseMx`), the company IP Company names by it (`company`), and the domains whose home pages redirect or link to it (`redirects`, `backlinks`). Each is absent on a plan that does not include it.

An address's answer carries its `reverseIp` and an AS's its `reverseAsn`.

Unlike an address, an AS or a domain is never cached and has no batch. `lookup` takes an IP address alone, and refuses anything else as a `bad_request` before sending it.

### Your own address

```php
$result = $client->myIp();
echo $result->ip;   // the address we saw this call come from
```

Same answer `lookup` would give for that address, and the same cost against your quota. It is deliberately not cached: which address you are is the whole question, and a machine that moves between networks would otherwise be told where it used to be.

### Your plan and usage

```php
$acct = $client->myEntitlement();
echo $acct->plan->key;          // the plan your organization is on
echo $acct->plan->name;         // its name to show, "Free" on free
echo $acct->usage->requests;    // 580
echo $acct->usage->windowEnd->format('c');   // when the quota resets
```

Usage counts against your organization's quota, from `windowStart` to `windowEnd`: the same number a lookup is gated on. `hardLimit` is where answers stop (on the free plan, the quota); `null` means never, the normal state of a paid plan with no overage cap, which is not the same as zero.

### Batch lookup

Look up many addresses at once. Bogons and cached answers are handled locally, and everything else goes to the batch endpoint in chunks of up to 1000 addresses and 512 KB, in parallel. The batch endpoint needs a paid plan:

```php
use InternetData\InternetDataException;

$results = $client->lookupBatch(['146.70.116.130', '8.8.8.8', '1.1.1.1']);

foreach ($results as $ip => $result) {
    if ($result instanceof InternetDataException) {
        echo "{$ip}: {$result->getMessage()}\n";
        continue;
    }
    echo "{$ip}: {$result->location->country}\n";
}
```

Results are keyed by address, in the order you first listed each one, so duplicates in your list collapse into a single entry and one address failing never loses the rest: it carries its error as its value, with the status the API would have given that address on its own. An address past the organization's quota carries a [`quota_exceeded` error](#a-spent-quota) as its value.

There's no limit on how many addresses you pass. How many chunks are in flight at once, how many times a failed chunk is retried, and how long each attempt may take are configurable per call:

```php
$results = $client->lookupBatch($manyIps, ['concurrency' => 4, 'retries' => 4, 'timeout' => 10]);
```

### Is that crawler really who it says?

Pass the `User-Agent` of the request you are deciding on, and on a paid plan that includes it the answer says whose bot it names and whether this address bears that out: `verified`, `spoofed`, `unverifiable` or `not_bot`. A free key's answer never carries it, and `userAgent` is then null. A batch takes one agent per address, keyed as you pass the address:

```php
$result = $client->lookup('66.249.66.1', ['userAgent' => $_SERVER['HTTP_USER_AGENT'] ?? '']);

if ($result->userAgent?->verdict === 'spoofed') {
    // Claims to be a crawler its operator does not run from here.
}

$results = $client->lookupBatch(['66.249.66.1', '146.70.116.130'], [
    'userAgents' => ['66.249.66.1' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
]);
```

`myIp` takes `userAgent` too. An empty agent is none. An answer with an agent is cached apart from the address's plain answer and from another agent's, and a private or reserved address is still answered locally, with no `userAgent`. A verdict the API adds later is read as it is served.

### Caching

Answers are cached by default, so repeat lookups of the same address are free:

```php
$client = new Client(new Options(apiKey: getenv('INTERNETDATA_API_KEY') ?: null));

$result = $client->lookup('146.70.116.130');   // API request
$result2 = $client->lookup('146.70.116.130');  // no API request, result was cached
```

You can change the default cache variables (max size, TTL in seconds, etc) on initialization, or even disable it:

```php
$client = new Client(new Options(apiKey: $key, cacheMaxSize: 50_000, cacheTtlSeconds: 6 * 60 * 60));
$clientNoCache = new Client(new Options(apiKey: $key, cache: false));
```

The cache lives on the client instance, so how much it buys you depends on how long that instance lives. A worker, a queue consumer or a long-running server gets the full benefit. Under PHP-FPM or mod_php the client is built for every request, so give it a PSR-16 cache that outlives the request, such as your framework's:

```php
$client = new Client(new Options(apiKey: $key, cacheStore: $cache));
```

Entries are keyed by a hash of your API key, the base URL and the address, so two keys never share an answer, and they live `cacheTtlSeconds`. The store's own eviction takes the place of `cacheMaxSize`, and a store that fails is a miss, never a failed lookup. `internetdata/symfony` and `internetdata/laravel` wire the framework's cache for you. Through it their lines for a failed lookup, such as a spent quota or a refused key, hold to once a minute, and each of their warnings about a setting to once an hour, across requests; with no `cacheStore` each holds per request, which under PHP-FPM is every request.

### Private and reserved addresses

Private, loopback, link-local, documentation and multicast addresses (and their IPv6 equivalents, including the 6to4 and Teredo ranges) aren't on the public internet. The library answers them locally, so they cost no request and no quota:

```php
$result = $client->lookup('192.168.1.1');
$result->isBogon;   // true, this answer was computed rather than served
$result->isVpn;     // false
```

The check is available on the client, which is handy when your inputs are addresses anyway:

```php
$client->isBogon('10.0.0.1');   // true
$client->isBogon('8.8.8.8');    // false
```

It is also callable on its own, if you want it without a client:

```php
use InternetData\Bogon;

Bogon::isBogon('10.0.0.1');   // true
```

### Errors

Failures throw an `InternetDataException` carrying a `kind` and an `isRetryable()` flag:

```php
use InternetData\InternetDataException;

try {
    $client->lookup('1.1.1.1');
} catch (InternetDataException $err) {
    echo $err->kind->value, ' ', $err->isRetryable() ? 'retryable' : 'final', "\n";
}
```

`kind` is one of `bad_request`, `unauthorized`, `forbidden`, `rate_limited`, `quota_exceeded`, `server_error` or `network`. The message is the API's own, and a database call's is its result code, so a refusal says which refusal it was: `NOT_LICENSED` and `LICENSE_EXPIRED` are both a `forbidden`, and only one of them is fixed by renewing.

Note that `rate_limited` and `quota_exceeded` both arrive as HTTP 429 and are not the same thing. A rate limit is when the API faces extreme traffic bursts and so retrying later works; but a 429 without `Retry-After` is `quota_exceeded`: the organization's quota is spent (or a paid key's overage cap is reached), and an address using no key has its own quota too. It lasts until the quota resets, so the library never retries it. A proxy in between can send one too. The database API has no quota, so you won't see `quota_exceeded` from it.

### A spent quota

When the quota runs out, `lookup`, `lookupAsn`, `lookupDomain` and `myIp` throw an `InternetDataException`. In a batch, the exception is the value for each address the API refused.

```php
use InternetData\ErrorKind;
use InternetData\InternetDataException;

try {
    $result = $client->lookup('146.70.116.130');
} catch (InternetDataException $e) {
    if ($e->kind !== ErrorKind::QuotaExceeded) {
        throw $e;
    }
    // Wait until the quota resets before you look up another address.
}
```

### Timeouts and retries

Each attempt gives up after 30 seconds, and a transient failure is retried twice. Both can be changed for the client, and for a single lookup:

```php
$client = new Client(new Options(apiKey: $key, timeout: 10, retries: 4));

$result = $client->lookup('146.70.116.130', ['timeout' => 2.5, 'retries' => 0]);
```

The timeout is in seconds and applies to each attempt, so a retried call can take longer in total. An attempt that runs out of time fails as a retryable `network` error. A database transfer as a whole isn't bound by it, since a large file takes as long as it takes. On Guzzle 8 it does limit the wait for storage to start answering, unless you pass an `httpClient` of your own or replace Guzzle's default handler.

### Database downloads

Every database call needs a key carrying the `db.download` scope, which you create in the [console](https://app.internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php). The Open databases are licensed to every organization from the start and are free under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/), and `list()` marks them `open`. The rest are licensed by contract; if your organization doesn't have a license yet, [request an evaluation](https://internetdata.io/contact?purpose=evaluation&subject=Evaluation+license&utm_source=readme&utm_medium=referral&utm_campaign=sdk-php). Then:

```php
foreach ($client->database->list() as $database) {
    echo "{$database->base}: {$database->standing}\n";   // bogon_ip: licensed
}
```

Every database call hangs off `$client->database`, which is where the sibling VPNDetection library keeps the same seven calls.

A license is held against a database FAMILY, while a download names one version, so the IDs you pass everywhere else come from `versions`:

```php
$database->base;                    // 'bogon_ip'
$database->versions[0]->id;         // 'bogon_ip_v1', the ID a download takes
$database->versions[0]->formats;    // ['csvgz', 'mmdb']
$database->licenseType;             // 'standard', or null when there is no license
```

#### Downloading

`download` streams a file straight to disk, so nothing bigger than a chunk is ever held in memory whatever the database weighs. It writes through a neighboring `.part` file and renames on success, so a transfer that dies half way leaves no truncated file that reads as a whole database:

```php
$written = $client->database->download('bogon_ip_v1', 'mmdb', '/srv/data/bogon_ip_v1.mmdb');
echo "{$written} bytes";
```

Pass a stream you opened instead of a path, and it stays yours to close:

```php
$handle = fopen('php://temp', 'w+b');
$client->database->download('bogon_ip_v1', 'csvgz', $handle);
```

`downloadUrl` hands back the time-limited link the API redirects to, without following it. The link authorizes itself, so it carries none of your credentials and you can pass it to whatever should run the transfer:

```php
$url = $client->database->downloadUrl('bogon_ip_v1', 'mmdb');
```

`downloadBytes` returns the file as a string. It holds the whole thing in memory, and the catalog spans seven orders of magnitude, so check `metadata` first for anything you have not measured: past your `memory_limit` this is a fatal error, not merely a slow one.

```php
$bytes = $client->database->downloadBytes('bogon_asn_v1', 'csvgz');
```

Each of the three downloads the build that is live unless you name one. A `database.updated` webhook names the build it announces and carries its `sha256`, so a receiver that downloads after the next publish asks for that build to get the file the hash is of:

```php
$client->database->download('vpn_ip_v1', 'mmdb', './vpn_ip_v1.mmdb', $event['data']['build']);
```

A build is kept 7 days. Past that the call throws `bad_request` with the message `BUILD_GONE`, and downloading without a build fetches the live one. A name that is not a build's shape (`20261105.0t53s5`) throws `InvalidArgumentException` before anything is sent.

#### What is inside, and whether it changed

`metadata` answers the schema, a few real rows, the row count and the size of every published format, without moving the file. Poll it to decide whether today's build is worth fetching, and to budget a transfer before you start it:

```php
$meta = $client->database->metadata('bogon_ip_v1');

$meta->updated->format('Y-m-d');   // '2026-09-04'
$meta->entries;                    // 44
$meta->size['csvgz'];              // 760
$meta->schema['csvgz'][0]->name;   // 'start_ip'
```

`download()` and `downloadBytes()` never compare checksums. Before replacing a database you use, download the file to a separate path and check its SHA-256.

```php
$path = '/srv/data/bogon_ip_v1.csv.gz.new';
$client->database->download('bogon_ip_v1', 'csvgz', $path);
$sums = $client->database->checksums('bogon_ip_v1', 'csvgz');

if (hash_file('sha256', $path) !== $sums->sha256) {
    throw new RuntimeException('Database checksum mismatch');
}
```

`checksums()` returns four digests for the current build. It takes no build ID. If a new build goes live between calls, or you download a specific older build, the checksums can differ. For a build named in a `database.updated` webhook, compare the file with the `sha256` from that event.

#### Download history

`downloads` lists your organization's recent attempts, newest first. Refusals are listed too, because a denial is what answers "it stopped working" and its absence answers nothing:

```php
foreach ($client->database->downloads(20) as $attempt) {
    echo "{$attempt->created->format('c')} {$attempt->databaseId} {$attempt->outcome}\n";
}
```

#### What your key can see

`list` is the catalog **as the API served it for your key**, and the library keeps no copy of its own.

### Sign in with OAuth (device flow)

A program running on the person's own machine can let them sign in with a browser and pick one of their API keys, instead of asking them to paste it:

```php
// $client is the Client built under Usage.
$device = $client->oauth->deviceAuthorization('your-client-id', [
    'scope' => 'account.read apikeys.read apikeys.reveal',
]);
echo "Open {$device->verificationUri()} and enter {$device->userCode()}\n";

$token = $client->oauth->pollDeviceToken('your-client-id', $device);
if ($token->apikey() === null) {
    throw new RuntimeException("no API key came back: none was picked, or it can't be shown again");
}
$keyed = new Client(new Options(apiKey: $token->apikey()));
```

A denied sign-in throws `OauthAccessDeniedException` and a code that ran out `OauthExpiredTokenException`. `$client->oauth->revoke('your-client-id', $token->refreshToken())` signs the machine out again. Only a client we registered, such as our CLI, can use the device flow: an app of your own signs people in with the authorization code flow below.

### Sign in with OAuth (authorization code)

An app that can take a browser redirect signs the person in there instead, with a PKCE pair made for that one sign-in:

```php
// $client is the Client built under Usage.
$redirectUri = 'http://127.0.0.1:8765/callback';
$pkce = $client->oauth->createPkce();

$url = $client->oauth->authorizationUrl('your-client-id', $redirectUri, $pkce->challenge, [
    'scope' => 'apikeys.use', 'state' => 'your-state',
]);
// Open $url in the browser. Its redirect to $redirectUri carries code and state.
$token = $client->oauth->exchangeAuthorizationCode('your-client-id', $code, $pkce->verifier(), $redirectUri);
```

Check that `state` came back as you sent it before you exchange `code`, which works once. The client ID can also be the https URL of a client metadata document your app serves, and such an app is never handed a key, so `$token->apikey()` stays `null`.

### Register a client

An app with no client ID, and no client metadata document to use as one, registers itself, then signs in with the `clientId` it gets back as the client ID for `authorizationUrl` and `exchangeAuthorizationCode`:

```php
// $client is the Client built under Usage.
$registration = $client->oauth->register(['http://127.0.0.1:8765/callback'], ['clientName' => 'Your App']);
```

Each redirect URI must be https on a public host name, or http on a loopback address, which then matches any port. Nothing is kept until a person approves the client, so an app with no client ID saved can register again.

### Absent is not false

The free plan's answer leaves out the address's company and abuse contact, the VPN, proxy, hosting, CDN, bot, carrier, satellite and service flags, the detail behind each flag but Tor's and relay's, the AS's type, the city, both Whois records and the hosted domains. A field your key does not include is `null`, which is not the same answer as `false`: `null` means "not in your plan", `false` means "checked, and no". That holds for every member, the eight flags `isBot`, `isCarrier`, `isSatellite`, `isSsh`, `isSmtp`, `isWeb`, `isDnsResolver` and `isBittorrent`, `asn->type`, `company` and `abuse` included: none reads `false`, `''` or an empty object when the answer leaves it out.

```php
$result->isVpn ?? false;          // when you only want the flag
$result->isVpn === null;          // on the free plan: not in your plan
$result->isCarrier === null;      // on the free plan: null, never false
$result->company === null;        // on the free plan: no company object
$result->asn->type;               // null on the free plan, never ''
$result->location->city;          // null on the free plan, never ''
```

## Upgrading from 3.x

Use PHP 8.3 or newer. The constructor arguments for your options and sign-in objects stay the same. To read a secret, add parentheses. For example, change `$token->refreshToken` to `$token->refreshToken()`.

| Object | Methods to use in place of properties |
|---|---|
| `Options` and `Middleware\Options` | `apiKey()`, `baseUrl()` |
| `Pkce` | `verifier()` |
| `TokenResponse` | `accessToken()`, `refreshToken()`, `apikey()` |
| `DeviceAuthorization` | `deviceCode()`, `userCode()`, `verificationUri()`, `verificationUriComplete()` |

This keeps keys, passwords in the base URL, tokens and sign-in codes and links out of PHP, Laravel and Symfony dumps of these objects. A dump of the value a method returns still shows it. If you save a token between runs, save the value in your secret store. `json_encode()` leaves the secrets out and `serialize()` throws on these objects.

On lookup details, AS prefixes and DNS records, `firstSeen` and `lastSeen` are now `DateTimeImmutable` when present. Use `$result->vpn?->lastSeen?->format('Y-m-d')` to get the previous string. A domain's `web->lastSeen` still returns a string. Middleware conditions still take dates as `YYYY-MM-DD`.

If you construct an `Asn` yourself, pass `country` and `rpkiStatus` after `prefix`. Both are required. The optional `type` argument comes last. Use named arguments to avoid mixing up the three strings.

For domains on an address or AS, replace `hostedDomains` with `reverseIp` or `reverseAsn`, respectively. For other domains on the same address as a domain, replace `cohostedDomains` with `reverseIp`.

Remove checks for `capReached` and catches for `CapReachedException`. [Handle a spent quota](#a-spent-quota) with `ErrorKind::QuotaExceeded`. Every successful lookup you cache now keeps the lifetime you configured.

For `X-Forwarded-For`, set `depth` to the number of trusted proxies that add an address. Send a request without that header through your proxies and count the addresses your app receives. Keep visitors from reaching your app around those proxies.

With a positive `depth`, a missing or shorter header makes the middleware use the connection's own address and log a warning. A depth that's too high can make your proxy look like the visitor. If the visitor supplies enough extra entries, the middleware can use an address they chose without warning.

For a custom middleware adapter, pass `connectionIp` to `RequestView`. It should read the peer directly, for example `fn () => $request->server->get('REMOTE_ADDR')`. If there is no peer, pass `fn () => null`. Omitting the callback uses `frameworkIp` for compatibility, which can return a forwarded address. The Laravel and Symfony adapters already pass the peer.

## Other Libraries

There are official InternetData client libraries available for many languages including PHP, Python, Go, Java, and Ruby. See our GitHub at https://github.com/internetdata for more.

## About InternetData

Geolocation, anonymity, ownership, network, service and domain data for any IP address, AS or domain, by API or as databases you download.

[<picture><source media="(prefers-color-scheme: dark)" srcset="https://s3.internetdata.io/internetdata-public/brand/logo-dark.svg"><img src="https://s3.internetdata.io/internetdata-public/brand/logo.svg" alt="InternetData" height="40"/></picture>](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php)

## License

This project is licensed under the [MIT License](LICENSE).
