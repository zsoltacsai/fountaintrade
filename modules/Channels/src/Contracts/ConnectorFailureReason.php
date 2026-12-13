<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

enum ConnectorFailureReason: string
{
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case NotFound = 'not_found';
    case RateLimited = 'rate_limited';
    case Unavailable = 'unavailable';
    case Timeout = 'timeout';
    case InvalidResponse = 'invalid_response';
    case TlsError = 'tls_error';
    case BlockedAddress = 'blocked_address';
    case UnsupportedVersion = 'unsupported_version';
}
