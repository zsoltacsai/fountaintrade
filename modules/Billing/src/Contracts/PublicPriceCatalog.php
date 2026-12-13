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
     * With a plan the list holds only the add-ons that plan may use; without one it holds every add-on,
     * each marked with the plans it is purchasable with.
     *
     * @return list<CatalogAddon>
     *
     * @throws PriceNotAvailable
     */
    public function addons(string $currency, ?string $plan = null): array;

    /**
     * @param  list<string>  $addons
     *
     * @throws PriceNotAvailable
     */
    public function quote(string $planSlug, array $addons, string $currency, BillingCycle $cycle): PriceQuote;
}
