<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\DomainCompany as WireDomainCompany;

/**
 * The company IP Company names by the domain, else by its registrable domain: the same company an
 * address lookup shows for its addresses. Every property is a string, `''` where none is named.
 */
final class DomainCompany
{
    public function __construct(
        /** The company, by the name most of its addresses carry in IP Company; `''` when IP Company names none by the domain. */
        public readonly string $name,
        /** Its domain, the registrable one when the domain looked up is a subdomain of it. */
        public readonly string $domain,
        /** What kind of organization: hosting, isp, business, education, government. */
        public readonly string $type,
        /** ISO 3166 country code, the one most of its addresses carry. */
        public readonly string $country,
    ) {
    }

    /** @internal */
    public static function fromWire(WireDomainCompany $w): self
    {
        return new self(
            name: $w->getName(),
            domain: $w->getDomain(),
            type: $w->getType(),
            country: $w->getCountry(),
        );
    }
}
