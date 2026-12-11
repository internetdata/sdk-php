<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\DomainIpRanges as WireDomainIpRanges;

/**
 * The organization's IP ranges, from Domain IP Ranges.
 */
final class DomainIpRanges
{
    public function __construct(
        /** The organization's domain, its main one where it has several. */
        public readonly string $domain,
        /** Where its home page redirects, when that is how it was reached. */
        public readonly string $redirectsTo,
        /** How many ranges it holds, across every domain in `domains`. */
        public readonly int $total,
        /** IPv4 addresses across them. */
        public readonly int $ipv4,
        /**
         * The first 1000, IPv4 before IPv6, the largest first.
         *
         * @var list<DomainIpRange>
         */
        public readonly array $ranges,
        /**
         * Each of the organization's domains its ranges are listed under, with its own counts; `null`
         * where the answer lists none.
         *
         * @var list<DomainIpRangesDomain>|null
         */
        public readonly ?array $domains = null,
    ) {
    }

    /** @internal */
    public static function fromWire(WireDomainIpRanges $w): self
    {
        return new self(
            domain: $w->getDomain(),
            redirectsTo: $w->getRedirectsTo(),
            total: $w->getTotal(),
            ipv4: $w->getIpv4(),
            ranges: array_map(DomainIpRange::fromWire(...), array_values($w->getRanges())),
            domains: $w->getDomains() === null
                ? null : array_map(DomainIpRangesDomain::fromWire(...), array_values($w->getDomains())),
        );
    }
}
