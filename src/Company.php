<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\Company as WireCompany;

/**
 * Who uses the address, from IP Company.
 *
 * A property only a paid plan or a free key's full answers carry is null on the free plan, which
 * means not in your plan. The rest are set whenever the object is, and read `''` where the answer
 * leaves out the whole object: the address's company is a paid plan's or a free key's full
 * answers', so a lookup without a key reads it empty. `array_key_exists('company', $result->raw)`
 * tells the two apart.
 */
final class Company
{
    public function __construct(
        /** Who uses the address. */
        public readonly string $name,
        /** Their domain. */
        public readonly string $domain,
        /**
         * What kind of organization: hosting, isp, business, education, government. On a paid plan or a free
         * key's full answers.
         */
        public readonly ?string $type = null,
        /** ISO 3166 country code. On a paid plan or a free key's full answers. */
        public readonly ?string $country = null,
    ) {
    }

    /** @internal */
    public static function fromWire(?WireCompany $w): self
    {
        if ($w === null) {
            return new self(name: '', domain: '');
        }
        return new self(
            name: $w->getName(),
            domain: $w->getDomain(),
            type: $w->getType(),
            country: $w->getCountry(),
        );
    }
}
