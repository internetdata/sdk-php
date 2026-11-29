<?php

declare(strict_types=1);

namespace InternetData;

/**
 * An answer with `cap_reached` true: the organization's lookups with every field are used up, and
 * the answer has the basics.
 *
 * Its kind is `QuotaExceeded`, which is never retried, and `$result` is the answer the call would
 * have returned, so a catch still has the basics. A lookup raises it whether the answer is fresh or
 * from the cache; a batch carries it as that address's value. The status is the 200 the API
 * answered with.
 *
 * Catch `InternetDataException` and test `$e->kind === ErrorKind::QuotaExceeded` to take this and
 * a `429` spent allowance alike, which carries no `$result`.
 *
 * @template T of Result|AsnResult|DomainResult
 */
final class CapReachedException extends InternetDataException
{
    public const MESSAGE = "this organization's lookups with every field are used up; this answer has the basics";

    /** @param T $result The answer, as the call returns one. */
    public function __construct(public readonly Result|AsnResult|DomainResult $result)
    {
        parent::__construct(ErrorKind::QuotaExceeded, self::MESSAGE, 200);
    }
}
