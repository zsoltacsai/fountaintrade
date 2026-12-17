<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class TaxCurrencyAmounts
{
    public int $gross;

    public function __construct(public int $net, public int $vat)
    {
        $this->gross = $net + $vat;
    }
}
