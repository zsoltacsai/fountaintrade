<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class TaxCurrencyAllocation
{
    /**
     * @param  list<TaxCurrencyAmounts>  $lines
     * @param  array<string, TaxCurrencyAmounts>  $summary
     */
    public function __construct(public array $lines, public array $summary, public TaxCurrencyAmounts $total) {}

    public static function key(int $vatRateBasisPoints, ?string $vatRateCode): string
    {
        return $vatRateBasisPoints.'|'.($vatRateCode ?? '');
    }
}
