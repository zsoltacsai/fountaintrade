<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;

final class ConnectorFailureMapper
{
    public static function map(ConnectorFailure $failure): InvalidChannelOperation
    {
        return InvalidChannelOperation::because(self::reasonFor($failure->reason));
    }

    public static function reasonFor(ConnectorFailureReason $reason): string
    {
        return match ($reason) {
            ConnectorFailureReason::Unauthorized, ConnectorFailureReason::Forbidden => 'store_unauthorized',
            ConnectorFailureReason::BlockedAddress => 'blocked_address',
            ConnectorFailureReason::UnsupportedVersion => 'unsupported_version',
            ConnectorFailureReason::TlsError => 'tls_error',
            ConnectorFailureReason::RateLimited => 'store_rate_limited',
            ConnectorFailureReason::NotFound, ConnectorFailureReason::Unavailable, ConnectorFailureReason::Timeout, ConnectorFailureReason::InvalidResponse => 'store_unreachable',
        };
    }
}
