<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce;

use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use Throwable;

final class TransportFailure
{
    private const array TLS_CURL_CODES = [35, 51, 58, 59, 60, 64, 66, 77, 82, 83, 90, 91];

    public static function reasonOf(Throwable $exception): ConnectorFailureReason
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if (preg_match('/cURL error (\d+)/', $cause->getMessage(), $matches) !== 1) {
                continue;
            }

            $code = (int) $matches[1];

            if ($code === 28) {
                return ConnectorFailureReason::Timeout;
            }

            if (in_array($code, self::TLS_CURL_CODES, true)) {
                return ConnectorFailureReason::TlsError;
            }
        }

        return ConnectorFailureReason::Unavailable;
    }
}
