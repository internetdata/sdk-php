<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\AbuseContact as WireAbuseContact;

/**
 * Where to report abuse from the address, from IP Abuse Contact.
 *
 * A property only a paid plan or a free key's full answers carry is null on the free plan, which
 * means not in your plan. The rest are set whenever the object is, and read `''` where the answer
 * leaves out the whole object: the address's abuse contact is a paid plan's or a free key's full
 * answers', so a lookup without a key reads it empty. `array_key_exists('abuse', $result->raw)`
 * tells the two apart.
 */
final class AbuseContact
{
    public function __construct(
        /** Where to report abuse from the address. */
        public readonly string $email,
        /** The contact. On a paid plan or a free key's full answers. */
        public readonly ?string $name = null,
        /** Its phone number. On a paid plan or a free key's full answers. */
        public readonly ?string $phone = null,
        /** Its postal address. On a paid plan or a free key's full answers. */
        public readonly ?string $address = null,
        /** ISO 3166 country code. On a paid plan or a free key's full answers. */
        public readonly ?string $country = null,
        /** The registry block it was derived from. On a paid plan or a free key's full answers. */
        public readonly ?string $network = null,
        /** ARIN reports the contact answered its yearly validation. On a paid plan or a free key's full answers. */
        public readonly ?bool $validated = null,
        /** Since when it has not. On a paid plan or a free key's full answers. */
        public readonly ?string $unvalidatedSince = null,
    ) {
    }

    /** @internal */
    public static function fromWire(?WireAbuseContact $w): self
    {
        if ($w === null) {
            return new self(email: '');
        }
        return new self(
            email: $w->getEmail(),
            name: $w->getName(),
            phone: $w->getPhone(),
            address: $w->getAddress(),
            country: $w->getCountry(),
            network: $w->getNetwork(),
            validated: $w->getValidated(),
            unvalidatedSince: $w->getUnvalidatedSince(),
        );
    }
}
