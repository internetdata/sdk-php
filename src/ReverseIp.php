<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\ReverseIp as WireReverseIp;

/**
 * From Reverse IP: how many registered domains resolve to the address, and the 10 most popular.
 * It replaces `Result::$hostedDomains`, which is the same object.
 */
final class ReverseIp
{
    public function __construct(
        /** How many registered domains resolve to the address. */
        public readonly int $total,
        /**
         * Up to 10 of them, the most popular first; `[]` when none does.
         *
         * @var list<string>|null
         */
        public readonly ?array $domains = null,
    ) {
    }

    /** @internal */
    public static function fromWire(WireReverseIp $w): self
    {
        return new self(
            total: $w->getTotal(),
            domains: $w->getDomains() === null ? null : array_values($w->getDomains()),
        );
    }
}
