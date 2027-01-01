<?php

declare(strict_types=1);

namespace InternetData;

use DateTimeImmutable;
use InternetData\Internal\Model\IspproxyDetail as WireIspproxyDetail;

/**
 * ISP Proxy IP's row: a proxy server in a datacenter, on address space an internet service provider
 * registers or announces, listed at least once in the last 90 days.
 *
 * Every property is set when the object is populated; the whole object is EMPTY (`isEmpty()`) when
 * its flag is false. It has no hit counts: those belong to `ProxyDetail`.
 */
final class IspproxyDetail
{
    public function __construct(
        /**
         * The proxy network's ID in its catalog, empty where unattributed, and the likely one below
         * `high` confidence.
         */
        public readonly ?string $provider = null,
        /** The name the catalog gives it. */
        public readonly ?string $providerName = null,
        /** The first day the address was listed as an ISP proxy, kept while it stays listed. */
        public readonly ?DateTimeImmutable $firstSeen = null,
        /** The last day it was listed, earlier than the newest day once it is no longer listed. */
        public readonly ?DateTimeImmutable $lastSeen = null,
        /**
         * How sure we are that the address is an ISP proxy: `high` where we're sure, `medium` where
         * it likely is, and `low` where we're less sure than that. A value the API adds reads as
         * served.
         */
        public readonly ?string $confidence = null,
    ) {
    }

    /** True when the API answered `{}`, which means the flag above it is false. */
    public function isEmpty(): bool
    {
        return $this->provider === null && $this->providerName === null && $this->firstSeen === null
            && $this->lastSeen === null && $this->confidence === null;
    }

    /** @internal */
    public static function fromWire(WireIspproxyDetail $w): self
    {
        return new self(
            provider: $w->getProvider(),
            providerName: $w->getProviderName(),
            firstSeen: Dates::immutable($w->getFirstSeen()),
            lastSeen: Dates::immutable($w->getLastSeen()),
            confidence: $w->getConfidence(),
        );
    }
}
