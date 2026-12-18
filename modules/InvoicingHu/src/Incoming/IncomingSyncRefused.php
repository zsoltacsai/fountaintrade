<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use RuntimeException;

final class IncomingSyncRefused extends RuntimeException
{
    public const string FEATURE_DISABLED = 'feature_disabled';

    public const string PACKAGE_NOT_ENTITLED = 'package_not_entitled';

    public const string NOT_AUTHORIZED = 'not_authorized';

    public const string CREDENTIALS_MISSING = 'credentials_missing';

    public const string ENVIRONMENT_UNAVAILABLE = 'environment_unavailable';

    public const string NAV_UNAVAILABLE = 'nav_unavailable';

    public const string SYNC_IN_PROGRESS = 'sync_in_progress';

    public const string RANGE_INVALID = 'range_invalid';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('Incoming invoice synchronisation refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
