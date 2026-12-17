<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use RuntimeException;

final class ExchangeRateUnavailable extends RuntimeException
{
    public const string CURRENCY_NOT_ENABLED = 'currency_not_enabled';

    public const string BASIS_NOT_DECLARED = 'basis_not_declared';

    public const string RATE_NOT_PUBLISHED = 'rate_not_published';

    public const string MANUAL_RATE_REQUIRED = 'manual_rate_required';

    public const string MANUAL_RATE_INVALID = 'manual_rate_invalid';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('The exchange rate is unavailable: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
