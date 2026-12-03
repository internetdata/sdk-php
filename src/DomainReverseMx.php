<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\DomainReverseMx as WireDomainReverseMx;

/**
 * From Reverse MX: the registered domains using the domain as their mail server, how many and the 10
 * most popular.
 */
final class DomainReverseMx
{
    public function __construct(
        /** How many other registered domains name this one in their own MX records. */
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
    public static function fromWire(WireDomainReverseMx $w): self
    {
        return new self(
            total: $w->getTotal(),
            domains: array_values($w->getDomains()),
        );
    }
}
