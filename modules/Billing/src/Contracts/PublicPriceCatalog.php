<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

interface PublicPriceCatalog
{
    public function currencyFor(?string $preferred): string;

    /**
     * @return list<CatalogPlan>
     *
     * @throws PriceNotAvailable
     */
    public function plans(string $currency): array;

    /**
     * @return list<CatalogAddon>
     *
     * @throws PriceNotAvailable
     */
    public function addons(string $currency): array;

    /**
     * @param  list<string>  $addons
     *
     * @throws PriceNotAvailable
     */
    public function quote(string $planSlug, array $addons, string $currency, BillingCycle $cycle): PriceQuote;
}
