<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\LookupResponse;

/**
 * What a lookup answers: what every database says about one address.
 *
 * A NULL property is one your plan does not include. It never means "we could not check", so null
 * and `false` are genuinely different answers: null is "not in your plan", `false` is "checked,
 * and no". Write `$result->isVpn ?? false` when you only care whether the address is flagged.
 *
 * Eight flags are a plain `bool` and never null: `isBot`, `isCarrier`, `isSatellite`, `isSsh`,
 * `isSmtp`, `isWeb`, `isDnsResolver` and `isBittorrent`. The free plan's answer leaves them out and
 * they read `false`, so for these `false` can also mean "not in your plan":
 * `array_key_exists('is_carrier', $result->raw)` tells the two apart. `company` and `abuse` are a
 * plain object and never null either: where the answer leaves them out, which a free plan's does,
 * each reads as an object with its `name` and `domain`, or its `email`, `''`.
 *
 * A detail object that is present but empty (`isEmpty()`) means the flag above it is false. A
 * populated one always carries every one of its properties.
 */
final class Result
{
    public function __construct(
        /** The address looked up, as parsed: `::ffff:a.b.c.d` answers as `a.b.c.d`. */
        public readonly string $ip,
        /**
         * Whether the address is reserved space. This library answers those itself, without a
         * request.
         */
        public readonly bool $isBogon,
        /** In Tor IP: a Tor exit. */
        public readonly bool $isTor,
        /** In Relay IP: an anonymizing relay such as iCloud Private Relay. */
        public readonly bool $isRelay,
        /** In Anycast IP: announced from many places at once. */
        public readonly bool $isAnycast,
        /** In Carrier IP: a mobile carrier's address space. On a paid plan or a free key's full answers. */
        public readonly bool $isCarrier,
        /** In Satellite IP: a satellite operator's address space. On a paid plan or a free key's full answers. */
        public readonly bool $isSatellite,
        /** In SSH IP: an SSH server answered here. On a paid plan or a free key's full answers. */
        public readonly bool $isSsh,
        /** In SMTP IP: a mail server answered here. On a paid plan or a free key's full answers. */
        public readonly bool $isSmtp,
        /** In Web IP: a web server answered here on port 80 or 443. On a paid plan or a free key's full answers. */
        public readonly bool $isWeb,
        /** In DNS Resolver IP: an open DNS resolver answered here. On a paid plan or a free key's full answers. */
        public readonly bool $isDnsResolver,
        /** In BitTorrent IP: a BitTorrent client was seen here in the last 90 days. On a paid plan or a free key's full answers. */
        public readonly bool $isBittorrent,
        /** Tor IP's row, empty when `isTor` is false. */
        public readonly ClassDetail $tor,
        /** Relay IP's row, empty when `isRelay` is false. */
        public readonly ClassDetail $relay,
        /** Where the address is. */
        public readonly Location $location,
        /** The network announcing the address. */
        public readonly Asn $asn,
        /**
         * Who uses the address. On a paid plan or a free key's full answers: an object with its
         * `name` and `domain` empty where the answer leaves it out.
         */
        public readonly Company $company,
        /**
         * The name the address's reverse DNS (PTR) record points to in IP RDNS, empty when it has
         * none.
         */
        public readonly string $hostname,
        /**
         * Where to report abuse from the address. On a paid plan or a free key's full answers: an
         * object with its `email` empty where the answer leaves it out.
         */
        public readonly AbuseContact $abuse,
        /** In VPN IP: a VPN service's server. On a paid plan or a free key's full answers. */
        public readonly ?bool $isVpn = null,
        /**
         * In Residential Proxy IP's 90-day window: a residential proxy exit. On a paid plan or a
         * free key's full answers.
         */
        public readonly ?bool $isResproxy = null,
        /** In Datacenter Proxy IP's 90-day window. On a paid plan or a free key's full answers. */
        public readonly ?bool $isDcproxy = null,
        /** In Mobile Proxy IP's 90-day window. On a paid plan or a free key's full answers. */
        public readonly ?bool $isMobproxy = null,
        /**
         * In Public Proxy IP: a public proxy listens here, or its traffic left from here. On
         * a paid plan or a free key's full answers.
         */
        public readonly ?bool $isPubproxy = null,
        /** In Hosting IP: a hosting or cloud network. On a paid plan or a free key's full answers. */
        public readonly ?bool $isHosting = null,
        /** In CDN IP: a content delivery network. On a paid plan or a free key's full answers. */
        public readonly ?bool $isCdn = null,
        /** VPN IP's row, empty when `isVpn` is false. On a paid plan or a free key's full answers. */
        public readonly ?ClassDetail $vpn = null,
        /** Residential Proxy IP's row, empty when `isResproxy` is false. On a paid plan or a free key's full answers. */
        public readonly ?ProxyDetail $resproxy = null,
        /** Datacenter Proxy IP's row, empty when `isDcproxy` is false. On a paid plan or a free key's full answers. */
        public readonly ?ProxyDetail $dcproxy = null,
        /** Mobile Proxy IP's row, empty when `isMobproxy` is false. On a paid plan or a free key's full answers. */
        public readonly ?ProxyDetail $mobproxy = null,
        /** Public Proxy IP's row, empty when `isPubproxy` is false. On a paid plan or a free key's full answers. */
        public readonly ?PubproxyDetail $pubproxy = null,
        /** Hosting IP's row, empty when `isHosting` is false. On a paid plan or a free key's full answers. */
        public readonly ?ClassDetail $hosting = null,
        /** CDN IP's row, empty when `isCdn` is false. On a paid plan or a free key's full answers. */
        public readonly ?ClassDetail $cdn = null,
        /** Carrier IP's row, empty when `isCarrier` is false. On a paid plan or a free key's full answers. */
        public readonly ?CarrierDetail $carrier = null,
        /** Satellite IP's row, empty when `isSatellite` is false. On a paid plan or a free key's full answers. */
        public readonly ?SatelliteDetail $satellite = null,
        /** SSH IP's row, empty when `isSsh` is false. On a paid plan or a free key's full answers. */
        public readonly ?SshDetail $ssh = null,
        /** SMTP IP's row, empty when `isSmtp` is false. On a paid plan or a free key's full answers. */
        public readonly ?SmtpDetail $smtp = null,
        /**
         * A row per port that answered, lowest first; `[]` when `isWeb` is false. On a paid plan or a free
         * key's full answers.
         *
         * @var list<WebDetail>|null
         */
        public readonly ?array $web = null,
        /** DNS Resolver IP's row, empty when `isDnsResolver` is false. On a paid plan or a free key's full answers. */
        public readonly ?DnsResolverDetail $dnsResolver = null,
        /** BitTorrent IP's row, empty when `isBittorrent` is false. On a paid plan or a free key's full answers. */
        public readonly ?BitTorrentDetail $bittorrent = null,
        /** IP Whois's most specific record covering the address. On a paid plan or a free key's full answers. */
        public readonly ?Whois $whois = null,
        /** IP RWHOIS's most specific network covering the address. On a paid plan or a free key's full answers. */
        public readonly ?Rwhois $rwhois = null,
        /** How many registered domains resolve to the address, and the 10 most popular. On a paid plan or a free key's full answers. */
        public readonly ?HostedDomains $hostedDomains = null,
        /**
         * On every answer to a key on the free plan, and on no other: `false` while the
         * organization's lookups of the UTC day answer every field, `true` once those are used up
         * and the answer has the basics.
         */
        public readonly ?bool $trialExpired = null,
        /**
         * The response exactly as it came off the wire, with its original names.
         *
         * @var array<string, mixed>
         */
        public readonly array $raw = [],
        /**
         * On every answer to a key on a paid plan, and on no other: `false` while the answer has
         * every field, `true` once its organization's overage cap is reached and the answer has
         * the basics. Lookups answered past the cap are not billed.
         */
        public readonly ?bool $capReached = null,
        /**
         * In Bot IP: an automated client's address, such as a search engine's or an AI company's
         * crawler, an uptime monitor, an internet scanner or a webhook sender. On a paid plan or a free
         * key's full answers.
         */
        public readonly bool $isBot = false,
        /** Bot IP's row, empty when `isBot` is false. On a paid plan or a free key's full answers. */
        public readonly ?BotDetail $bot = null,
        /**
         * The agent a `User-Agent` sent with the lookup names, and whether the address bears it
         * out. Only on an answer to a lookup that sent one, with every field.
         */
        public readonly ?UserAgentVerdict $userAgent = null,
    ) {
    }

    /**
     * @internal
     *
     * The one place the wire's snake_case becomes idiomatic camelCase. The
     * generated model already distinguishes an ABSENT member from one that is
     * present and false, so every assignment here is a straight copy and a plan
     * that includes a field and answers `false` keeps it. The eight flags
     * above are held at `bool`, so an absent one reads `false` until the next major, and
     * `company` and `abuse` are held at their object, so an absent one reads empty.
     *
     * @param array<string, mixed> $raw
     */
    public static function fromWire(LookupResponse $w, array $raw): self
    {
        return new self(
            ip: $w->getIp(),
            isBogon: $w->getIsBogon(),
            isTor: $w->getIsTor(),
            isRelay: $w->getIsRelay(),
            isAnycast: $w->getIsAnycast(),
            isCarrier: $w->getIsCarrier() ?? false,
            isSatellite: $w->getIsSatellite() ?? false,
            isSsh: $w->getIsSsh() ?? false,
            isSmtp: $w->getIsSmtp() ?? false,
            isWeb: $w->getIsWeb() ?? false,
            isDnsResolver: $w->getIsDnsResolver() ?? false,
            isBittorrent: $w->getIsBittorrent() ?? false,
            tor: ClassDetail::fromWire($w->getTor()),
            relay: ClassDetail::fromWire($w->getRelay()),
            location: Location::fromWire($w->getLocation()),
            asn: Asn::fromWire($w->getAsn()),
            company: Company::fromWire($w->getCompany()),
            hostname: $w->getHostname(),
            abuse: AbuseContact::fromWire($w->getAbuse()),
            isVpn: $w->getIsVpn(),
            isResproxy: $w->getIsResproxy(),
            isDcproxy: $w->getIsDcproxy(),
            isMobproxy: $w->getIsMobproxy(),
            isPubproxy: $w->getIsPubproxy(),
            isHosting: $w->getIsHosting(),
            isCdn: $w->getIsCdn(),
            vpn: $w->getVpn() === null ? null : ClassDetail::fromWire($w->getVpn()),
            resproxy: $w->getResproxy() === null ? null : ProxyDetail::fromWire($w->getResproxy()),
            dcproxy: $w->getDcproxy() === null ? null : ProxyDetail::fromWire($w->getDcproxy()),
            mobproxy: $w->getMobproxy() === null ? null : ProxyDetail::fromWire($w->getMobproxy()),
            pubproxy: $w->getPubproxy() === null ? null : PubproxyDetail::fromWire($w->getPubproxy()),
            hosting: $w->getHosting() === null ? null : ClassDetail::fromWire($w->getHosting()),
            cdn: $w->getCdn() === null ? null : ClassDetail::fromWire($w->getCdn()),
            carrier: $w->getCarrier() === null ? null : CarrierDetail::fromWire($w->getCarrier()),
            satellite: $w->getSatellite() === null ? null : SatelliteDetail::fromWire($w->getSatellite()),
            ssh: $w->getSsh() === null ? null : SshDetail::fromWire($w->getSsh()),
            smtp: $w->getSmtp() === null ? null : SmtpDetail::fromWire($w->getSmtp()),
            web: $w->getWeb() === null
                ? null
                : array_map(WebDetail::fromWire(...), array_values($w->getWeb())),
            dnsResolver: $w->getDnsResolver() === null
                ? null
                : DnsResolverDetail::fromWire($w->getDnsResolver()),
            bittorrent: $w->getBittorrent() === null ? null : BitTorrentDetail::fromWire($w->getBittorrent()),
            whois: $w->getWhois() === null ? null : Whois::fromWire($w->getWhois()),
            rwhois: $w->getRwhois() === null ? null : Rwhois::fromWire($w->getRwhois()),
            hostedDomains: $w->getHostedDomains() === null
                ? null
                : HostedDomains::fromWire($w->getHostedDomains()),
            trialExpired: $w->getTrialExpired(),
            capReached: $w->getCapReached(),
            raw: $raw,
            isBot: $w->getIsBot() ?? false,
            bot: $w->getBot() === null ? null : BotDetail::fromWire($w->getBot()),
            userAgent: $w->getUserAgent() === null ? null : UserAgentVerdict::fromWire($w->getUserAgent()),
        );
    }
}
