<?php

declare(strict_types=1);

namespace InternetData;

/**
 * An answer with `cap_reached` true (none does today): the API answers a spent quota with a `429`,
 * which is raised as `QuotaExceeded` with no result.
 *
 * Its kind is `QuotaExceeded`, which is never retried, and `$result` is the answer the call would
 * have returned, so an integration never runs on without the fields it was built on. A lookup
 * raises it whether the answer is fresh or from the cache; a batch carries it as that address's
 * value. The status is the 200 the API answered with.
 *
 * Catch `InternetDataException` and test `$e->kind === ErrorKind::QuotaExceeded` to take this and
 * a `429` spent quota alike, which carries no `$result`.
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
