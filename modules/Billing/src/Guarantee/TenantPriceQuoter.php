<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Guarantee;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PriceQuote;
use FountainTrade\Billing\Prices\EloquentPublicPriceCatalog;
use FountainTrade\Billing\Prices\PriceList;

final readonly class TenantPriceQuoter
{
    public function __construct(
        private PriceLockManager $locks,
        private PriceList $prices,
        private EloquentPublicPriceCatalog $catalog,
    ) {}

    /**
     * @param  list<string>  $addons
     *
     * @throws PriceNotAvailable
     */
    public function quote(int $tenantId, string $planSlug, array $addons, string $currency, BillingCycle $cycle): PriceQuote
    {
        $lock = $this->locks->activeFor($tenantId);

        if ($lock !== null && strtoupper($lock->currency) === strtoupper($currency)) {
            $book = $this->prices->version($lock->price_version);

            if ($book->hasCurrency($currency)) {
                try {
                    return $this->catalog->quoteFromBook($book, $planSlug, $addons, $currency, $cycle);
                } catch (PriceNotAvailable) {
                }
            }
        }

        return $this->catalog->quote($planSlug, $addons, $currency, $cycle);
    }
}
