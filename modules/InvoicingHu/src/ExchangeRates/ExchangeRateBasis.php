<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\ExchangeRates;

enum ExchangeRateBasis: string
{
    case Mnb = 'mnb';
    case Ecb = 'ecb';
    case Manual = 'manual';

    public function isOfficial(): bool
    {
        return $this !== self::Manual;
    }
}
