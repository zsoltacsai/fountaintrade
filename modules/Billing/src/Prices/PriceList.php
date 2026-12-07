<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Models\Price;

final class PriceList
{
    public function activeVersion(): ?int
    {
        $version = Price::query()->where('status', Price::STATUS_ACTIVE)->max('price_version');

        return $version === null ? null : (int) $version;
    }

    public function latestVersion(): int
    {
        return (int) Price::query()->max('price_version');
    }

    /**
     * @throws PriceNotAvailable
     */
    public function active(): PriceBook
    {
        $version = $this->activeVersion() ?? throw PriceNotAvailable::noActiveVersion();

        return $this->version($version);
    }

    public function version(int $version): PriceBook
    {
        $amounts = [];

        foreach (Price::query()->where('price_version', $version)->get() as $price) {
            $amounts[PriceBook::key($price->item_type, $price->item_slug, $price->currency, BillingCycle::from($price->cycle))] = $price->amount_minor;
        }

        return new PriceBook($version, $amounts);
    }
}
