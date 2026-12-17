<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\ExchangeRates;

use RuntimeException;

final class ExchangeRateImportFailed extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self('The exchange rate import failed: '.$reason);
    }
}
