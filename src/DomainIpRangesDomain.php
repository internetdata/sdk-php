<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\DomainIpRangesDomain as WireDomainIpRangesDomain;

/**
 * One of the organization's domains, with the ranges listed under it.
 */
final class DomainIpRangesDomain
{
    public function __construct(
        /** The domain. */
        public readonly string $domain,
        /** How many ranges are listed under it. */
        public readonly int $total,
        /** IPv4 addresses across them. */
        public readonly int $ipv4,
    ) {
    }

    /** @internal */
    public static function fromWire(WireDomainIpRangesDomain $w): self
    {
        return new self(
            domain: $w->getDomain(),
            total: $w->getTotal(),
            ipv4: $w->getIpv4(),
        );
    }
}
