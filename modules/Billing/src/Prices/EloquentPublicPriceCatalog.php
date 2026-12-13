<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\CatalogAddon;
use FountainTrade\Billing\Contracts\CatalogPlan;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PriceQuote;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Entitlements\AddonData;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;

final readonly class EloquentPublicPriceCatalog implements PublicPriceCatalog
{
    public const string FALLBACK_CURRENCY = 'EUR';

    public function __construct(
        private PriceList $prices,
        private PriceCalculator $calculator,
        private PlanRepository $plans,
    ) {}

    public function currencyFor(?string $preferred): string
    {
        $preferred = $preferred === null ? null : strtoupper($preferred);

        if ($preferred !== null && $this->prices->active()->hasCurrency($preferred)) {
            return $preferred;
        }

        return self::FALLBACK_CURRENCY;
    }

    public function plans(string $currency): array
    {
        return $this->plansFromBook($this->prices->active(), $currency);
    }

    /**
     * @return list<CatalogPlan>
     *
     * @throws PriceNotAvailable
     */
    public function plansFromBook(PriceBook $book, string $currency): array
    {
        return array_map(
            fn (PlanData $plan): CatalogPlan => new CatalogPlan(
                $plan->slug,
                $plan->nameHu,
                $plan->nameEn,
                $plan->descriptionHu,
                $plan->descriptionEn,
                $book->amount(Price::TYPE_PLAN, $plan->slug, $currency, BillingCycle::Monthly)
                    ?? throw PriceNotAvailable::for(Price::TYPE_PLAN, $plan->slug, $currency, BillingCycle::Monthly),
                $book->amount(Price::TYPE_PLAN, $plan->slug, $currency, BillingCycle::Yearly)
                    ?? throw PriceNotAvailable::for(Price::TYPE_PLAN, $plan->slug, $currency, BillingCycle::Yearly),
            ),
            $this->plans->public(),
        );
    }

    public function addons(string $currency, ?string $plan = null): array
    {
        $book = $this->prices->active();
        $addons = array_values(array_filter(
            $this->plans->allAddons(),
            static fn (AddonData $addon): bool => $plan === null || $addon->isEligibleFor($plan),
        ));

        return array_map(
            fn (AddonData $addon): CatalogAddon => new CatalogAddon(
                $addon->slug,
                $addon->nameHu,
                $addon->nameEn,
                $addon->descriptionHu,
                $addon->descriptionEn,
                $book->amount(Price::TYPE_ADDON, $addon->slug, $currency, BillingCycle::Monthly)
                    ?? throw PriceNotAvailable::for(Price::TYPE_ADDON, $addon->slug, $currency, BillingCycle::Monthly),
                $book->amount(Price::TYPE_ADDON, $addon->slug, $currency, BillingCycle::Yearly)
                    ?? throw PriceNotAvailable::for(Price::TYPE_ADDON, $addon->slug, $currency, BillingCycle::Yearly),
                $addon->eligiblePlans,
            ),
            $addons,
        );
    }

    public function quote(string $planSlug, array $addons, string $currency, BillingCycle $cycle): PriceQuote
    {
        return $this->quoteFromBook($this->prices->active(), $planSlug, $addons, $currency, $cycle);
    }

    /**
     * @param  list<string>  $addons
     *
     * @throws PriceNotAvailable
     */
    public function quoteFromBook(PriceBook $book, string $planSlug, array $addons, string $currency, BillingCycle $cycle): PriceQuote
    {
        $plan = $this->plans->find($planSlug);

        if (! $plan instanceof PlanData || ! $plan->isPublic) {
            throw PriceNotAvailable::notSelectable($planSlug);
        }

        $known = [];

        foreach ($this->plans->allAddons() as $addon) {
            $known[$addon->slug] = $addon;
        }

        foreach ($addons as $slug) {
            if (! isset($known[$slug]) || ! $known[$slug]->isEligibleFor($plan->slug)) {
                throw PriceNotAvailable::for(Price::TYPE_ADDON, $slug, $currency, $cycle);
            }
        }

        return $this->calculator->quote($book, $plan, $addons, $currency, $cycle);
    }
}
