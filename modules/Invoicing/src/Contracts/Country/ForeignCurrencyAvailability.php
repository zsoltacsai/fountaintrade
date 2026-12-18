<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class ForeignCurrencyAvailability
{
    /**
     * @param  list<string>  $currencies
     */
    public function __construct(
        public string $taxCurrency,
        public array $currencies,
        public ?string $basis,
    ) {}

    public function manualRateRequired(): bool
    {
        return $this->basis === 'manual';
    }
}
