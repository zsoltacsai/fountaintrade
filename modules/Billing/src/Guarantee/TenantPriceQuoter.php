<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Guarantee;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\CatalogPlan;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PriceQuote;
use FountainTrade\Billing\Models\PriceLock;
use FountainTrade\Billing\Prices\EloquentPublicPriceCatalog;
use FountainTrade\Billing\Prices\PriceBook;
use FountainTrade\Billing\Prices\PriceList;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class TenantPriceQuoter
{
    public function __construct(
        private PriceLockManager $locks,
        private PriceList $prices,
        private EloquentPublicPriceCatalog $catalog,
    ) {}

    /**
     * @return list<CatalogPlan>
     *
     * @throws PriceNotAvailable
     */
    public function plans(int $tenantId, string $currency): array
    {
        $plans = $this->catalog->plans($currency);
        $lock = $this->locks->activeFor($tenantId);

        if ($lock === null) {
            return $plans;
        }

        return array_map(function (CatalogPlan $plan) use ($lock, $currency): CatalogPlan {
            $book = $this->lockedBook($lock, $plan->slug, $currency);

            if ($book === null) {
                return $plan;
            }

            try {
                foreach ($this->catalog->plansFromBook($book, $currency) as $locked) {
                    if ($locked->slug === $plan->slug) {
                        return $locked;
                    }
                }
            } catch (PriceNotAvailable) {
            }

            return $plan;
        }, $plans);
    }

    /**
     * @param  list<string>  $addons
     *
     * @throws PriceNotAvailable
     */
    public function quote(int $tenantId, string $planSlug, array $addons, string $currency, BillingCycle $cycle): PriceQuote
    {
        $active = $this->catalog->quote($planSlug, $addons, $currency, $cycle);
        $lock = $this->locks->activeFor($tenantId);
        $book = $lock === null ? null : $this->lockedBook($lock, $planSlug, $currency);

        if ($book === null) {
            return $active;
        }

        try {
            $locked = $this->catalog->quoteFromBook($book, $planSlug, [], $currency, $cycle);
        } catch (PriceNotAvailable) {
            return $active;
        }

        $lines = [$locked->lines[0], ...array_slice($active->lines, 1)];
        $subtotal = Money::sum(...array_map(static fn ($line): Money => $line->amount, $lines));

        return new PriceQuote($active->currency, $cycle, $book->version, $lines, $subtotal, Money::zero($active->currency), $subtotal);
    }

    private function lockedBook(PriceLock $lock, string $planSlug, string $currency): ?PriceBook
    {
        if (strtoupper($lock->currency) !== strtoupper($currency) || ! $this->locks->coversPlan($lock, $planSlug)) {
            return null;
        }

        $book = $this->prices->version($lock->price_version);

        return $book->hasCurrency($currency) ? $book : null;
    }
}
