<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final class NavErrorClassifier
{
    private const array AUTHENTICATION = [
        'INVALID_SECURITY_USER',
        'NOT_REGISTERED_CUSTOMER',
        'INVALID_CUSTOMER',
        'INVALID_USER_RELATION',
        'FORBIDDEN',
        'INVALID_REQUEST_SIGNATURE',
        'INVALID_PASSWORD_HASH_CRYPTO',
        'INVALID_REQUEST_SIGNATURE_HASH_CRYPTO',
    ];

    private const array TRANSIENT = [
        'MAINTENANCE_MODE',
        'TOO_MANY_REQUESTS',
        'SERVICE_UNAVAILABLE',
        'OPERATION_FAILED',
        'REQUEST_ID_NOT_UNIQUE',
    ];

    private const array TRANSIENT_STATUSES = [429, 500, 502, 503, 504, 527];

    public static function classify(?int $httpStatus, ?string $errorCode): NavCallOutcome
    {
        if ($errorCode !== null && in_array($errorCode, self::AUTHENTICATION, true)) {
            return NavCallOutcome::Halted;
        }

        if ($errorCode !== null && in_array($errorCode, self::TRANSIENT, true)) {
            return NavCallOutcome::RetryLater;
        }

        if ($httpStatus !== null && in_array($httpStatus, self::TRANSIENT_STATUSES, true)) {
            return NavCallOutcome::RetryLater;
        }

        return NavCallOutcome::Rejected;
    }
}
