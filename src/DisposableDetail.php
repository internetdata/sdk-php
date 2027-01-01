<?php

declare(strict_types=1);

namespace InternetData;

use DateTimeImmutable;
use InternetData\Internal\Model\DisposableDetail as WireDisposableDetail;

/**
 * Disposable Domain's row for the domain.
 *
 * Every property is set when the object is populated; the whole object is EMPTY (`isEmpty()`) when
 * its flag is false.
 */
final class DisposableDetail
{
    public function __construct(
        /** `high`, `medium` or `low`. */
        public readonly ?string $confidence = null,
        /**
         * The providers behind it.
         *
         * @var list<string>|null
         */
        public readonly ?array $providers = null,
        /** The first day seen in use. */
        public readonly ?DateTimeImmutable $firstSeen = null,
        /** The last day seen in use. */
        public readonly ?DateTimeImmutable $lastSeen = null,
    ) {
    }

    /** True when the API answered `{}`, which means the flag above it is false. */
    public function isEmpty(): bool
    {
        return $this->confidence === null && $this->providers === null && $this->firstSeen === null
            && $this->lastSeen === null;
    }

    /** @internal */
    public static function fromWire(WireDisposableDetail $w): self
    {
        return new self(
            confidence: $w->getConfidence(),
            providers: $w->getProviders() === null ? null : array_values($w->getProviders()),
            firstSeen: Dates::immutable($w->getFirstSeen()),
            lastSeen: Dates::immutable($w->getLastSeen()),
        );
    }
}
