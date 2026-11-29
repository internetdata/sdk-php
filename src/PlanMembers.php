<?php

declare(strict_types=1);

namespace InternetData;

/**
 * The lookup members a plan's answer may leave out but never serves as null: eight flags, the
 * AS's `type`, and the address's `company` and `abuse`. Absent they read null on the result; one
 * served as null breaks the spec, and is refused.
 *
 * @internal
 */
final class PlanMembers
{
    /** The eight flags, by the property a caller reads and the name the wire serves it under. */
    public const FLAGS = [
        'isBot' => 'is_bot',
        'isCarrier' => 'is_carrier',
        'isSatellite' => 'is_satellite',
        'isSsh' => 'is_ssh',
        'isSmtp' => 'is_smtp',
        'isWeb' => 'is_web',
        'isDnsResolver' => 'is_dns_resolver',
        'isBittorrent' => 'is_bittorrent',
    ];

    /** The member of an `Asn` the answer may leave out, by wire name. */
    public const ASN = 'type';

    /** The objects of a `Result` the answer may leave out, by the name a caller reads and the wire serves. */
    public const OBJECTS = ['company', 'abuse'];
}
