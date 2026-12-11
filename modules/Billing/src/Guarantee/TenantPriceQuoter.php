<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Guarantee;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\CatalogPlan;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PriceQuote;
use FountainTrade\Billing\Prices\EloquentPublicPriceCatalog;
use FountainTrade\Billing\Prices\PriceBook;
use FountainTrade\Billing\Prices\PriceList;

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
        $book = $this->lockedBook($tenantId, $currency);

        if ($book !== null) {
            try {
                return $this->catalog->plansFromBook($book, $currency);
            } catch (PriceNotAvailable) {
            }
        }

        return $this->catalog->plans($currency);
    }

    /**
     * @param  list<string>  $addons
     *
     * @throws PriceNotAvailable
     */
    public function quote(int $tenantId, string $planSlug, array $addons, string $currency, BillingCycle $cycle): PriceQuote
    {
        $book = $this->lockedBook($tenantId, $currency);

        if ($book !== null) {
            try {
                return $this->catalog->quoteFromBook($book, $planSlug, $addons, $currency, $cycle);
            } catch (PriceNotAvailable) {
            }
        }

        return $this->catalog->quote($planSlug, $addons, $currency, $cycle);
    }

    private function lockedBook(int $tenantId, string $currency): ?PriceBook
    {
        $lock = $this->locks->activeFor($tenantId);

        if ($lock === null || strtoupper($lock->currency) !== strtoupper($currency)) {
            return null;
        }

        $book = $this->prices->version($lock->price_version);

        return $book->hasCurrency($currency) ? $book : null;
    }
}
