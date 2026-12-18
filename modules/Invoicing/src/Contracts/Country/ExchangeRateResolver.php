<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

interface ExchangeRateResolver
{
    public function taxCurrency(): string;

    public function supports(int $tenantId, string $currencyCode): bool;

    public function availability(int $tenantId): ?ForeignCurrencyAvailability;

    /**
     * @throws ExchangeRateUnavailable
     */
    public function resolve(int $tenantId, string $currencyCode, CarbonImmutable $on, ?ManualExchangeRate $manual): DocumentExchangeRate;
}
