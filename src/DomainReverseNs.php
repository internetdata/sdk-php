<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\DomainReverseNs as WireDomainReverseNs;

/**
 * From Reverse NS: the registered domains using the domain as their nameserver, how many and the 10
 * most popular.
 */
final class DomainReverseNs
{
    public function __construct(
        /** How many other registered domains name this one in their own NS records. */
        public readonly int $total,
        /**
         * Up to 10 of them, the most popular first, the domain itself left out; `[]` when none does.
         *
         * @var list<string>
         */
        public readonly array $domains,
    ) {
    }

    /** @internal */
    public static function fromWire(WireDomainReverseNs $w): self
    {
        return new self(
            total: $w->getTotal(),
            domains: array_values($w->getDomains()),
        );
    }
}
