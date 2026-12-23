<?php

declare(strict_types=1);

namespace InternetData;

/**
 * Why a request failed.
 *
 * `RateLimited` and `QuotaExceeded` both arrive as HTTP 429 and are NOT the same
 * thing. A rate limit is the API protecting itself and carries `Retry-After`;
 * retrying works. A spent quota carries no such header: the organization's, or with
 * no key the address's own. Retrying will not help until it resets, or, for an
 * organization's, until overage is turned on or its cap raised.
 * The header is the only thing that distinguishes them.
 */
enum ErrorKind: string
{
    case BadRequest = 'bad_request';
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case RateLimited = 'rate_limited';
    case QuotaExceeded = 'quota_exceeded';
    case ServerError = 'server_error';
    case Network = 'network';
}
