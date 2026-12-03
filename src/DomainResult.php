<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\DomainLookupResponse;

/**
 * What a domain lookup answers: what every database says about one domain.
 *
 * A NULL property is one your plan does not include. It never means "we could not check", so null
 * and `false` are genuinely different answers: null is "not in your plan", `false` is "checked,
 * and no". Write `$result->isDisposable ?? false` when you only care whether the domain is
 * flagged.
 *
 * A detail object that is present but empty (`isEmpty()`) means the flag above it is false. A
 * populated one always carries every one of its properties.
 */
final class DomainResult
{
    public function __construct(
        /** The domain, lowercase and in punycode. */
        public readonly string $domain,
        /** In Domain List: a registered domain. */
        public readonly bool $isRegistered,
        /** It has A records. */
        public readonly bool $hasA,
        /** It has AAAA records. */
        public readonly bool $hasAaaa,
        /** It has MX records. */
        public readonly bool $hasMx,
        /** It has NS records. */
        public readonly bool $hasNs,
        /** It has a CNAME record. */
        public readonly bool $hasCname,
        /** In Disposable Domain. On a paid plan or a free key's full answers. */
        public readonly ?bool $isDisposable = null,
        /** Its records in Domain DNS, up to 100 of each type. On a paid plan or a free key's full answers. */
        public readonly ?DomainDns $dns = null,
        /** Its organization's IP ranges, from Domain IP Ranges. On a paid plan or a free key's full answers. */
        public readonly ?DomainIpRanges $ipRanges = null,
        /** Disposable Domain's row, empty when `isDisposable` is false. On a paid plan or a free key's full answers. */
        public readonly ?DisposableDetail $disposable = null,
        /**
         * The response exactly as it came off the wire, with its original names.
         *
         * @var array<string, mixed>
         */
        public readonly array $raw = [],
        /**
         * On every answer to a key: `false` while the answer has every field, `true` once its
         * organization's allowance is used up and the answer has the basics. A lookup with it true
         * raises `CapReachedException`, which carries this result.
         */
        public readonly ?bool $capReached = null,
        /**
         * The network announcing each address in `dns.a` and then `dns.aaaa`, from IP ASN; `[]` where
         * it resolves to none. On a paid plan or a free key's full answers.
         *
         * @var list<DomainHost>|null
         */
        public readonly ?array $hosting = null,
        /**
         * The other registered domains on its first IPv4 address. On a paid plan or a free key's full answers.
         *
         * @deprecated Read `reverseIp`, the same object. It is served beside this until the next major version.
         */
        public readonly ?CohostedDomains $cohostedDomains = null,
        /** What our crawl last read of its home page. On a paid plan or a free key's full answers. */
        public readonly ?DomainWeb $web = null,
        /** The registered domains whose home page redirects to it. On a paid plan or a free key's full answers. */
        public readonly ?DomainRedirects $redirects = null,
        /** The registered domains whose home page links to it. On a paid plan or a free key's full answers. */
        public readonly ?DomainBacklinks $backlinks = null,
        /**
         * The other registered domains on its first IPv4 address, from Reverse IP. On a paid plan or a free
         * key's full answers. It replaces `cohostedDomains`.
         */
        public readonly ?DomainReverseIp $reverseIp = null,
        /** The registered domains using it as their nameserver, from Reverse NS. On a paid plan or a free key's full answers. */
        public readonly ?DomainReverseNs $reverseNs = null,
        /** The registered domains using it as their mail server, from Reverse MX. On a paid plan or a free key's full answers. */
        public readonly ?DomainReverseMx $reverseMx = null,
        /** The company IP Company names by the domain. On a paid plan or a free key's full answers. */
        public readonly ?DomainCompany $company = null,
    ) {
    }

    /**
     * @internal
     *
     * The one place the wire's snake_case becomes idiomatic camelCase. The
     * generated model already distinguishes an ABSENT member from one that is
     * present and false, so every assignment here is a straight copy and a plan
     * that includes a field and answers `false` keeps it.
     *
     * @param array<string, mixed> $raw
     */
    public static function fromWire(DomainLookupResponse $w, array $raw): self
    {
        return new self(
            domain: $w->getDomain(),
            isRegistered: $w->getIsRegistered(),
            hasA: $w->getHasA(),
            hasAaaa: $w->getHasAaaa(),
            hasMx: $w->getHasMx(),
            hasNs: $w->getHasNs(),
            hasCname: $w->getHasCname(),
            isDisposable: $w->getIsDisposable(),
            dns: $w->getDns() === null ? null : DomainDns::fromWire($w->getDns()),
            ipRanges: $w->getIpRanges() === null ? null : DomainIpRanges::fromWire($w->getIpRanges()),
            disposable: $w->getDisposable() === null ? null : DisposableDetail::fromWire($w->getDisposable()),
            capReached: $w->getCapReached(),
            raw: $raw,
            hosting: $w->getHosting() === null ? null : array_map(DomainHost::fromWire(...), array_values($w->getHosting())),
            cohostedDomains: $w->getCohostedDomains() === null
                ? null : CohostedDomains::fromWire($w->getCohostedDomains()),
            web: $w->getWeb() === null ? null : DomainWeb::fromWire($w->getWeb()),
            redirects: $w->getRedirects() === null ? null : DomainRedirects::fromWire($w->getRedirects()),
            backlinks: $w->getBacklinks() === null ? null : DomainBacklinks::fromWire($w->getBacklinks()),
            reverseIp: $w->getReverseIp() === null ? null : DomainReverseIp::fromWire($w->getReverseIp()),
            reverseNs: $w->getReverseNs() === null ? null : DomainReverseNs::fromWire($w->getReverseNs()),
            reverseMx: $w->getReverseMx() === null ? null : DomainReverseMx::fromWire($w->getReverseMx()),
            company: $w->getCompany() === null ? null : DomainCompany::fromWire($w->getCompany()),
        );
    }
}
