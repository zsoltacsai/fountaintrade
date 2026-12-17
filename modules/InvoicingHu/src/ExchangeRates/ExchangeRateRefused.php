<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\ExchangeRates;

use RuntimeException;

final class ExchangeRateRefused extends RuntimeException
{
    public const string UNAVAILABLE = 'unavailable';

    public const string NOTIFICATION_REQUIRED = 'notification_required';

    public const string BASIS_LOCKED = 'basis_locked';

    public const string NOT_DECLARED = 'not_declared';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('The exchange rate setting was refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
