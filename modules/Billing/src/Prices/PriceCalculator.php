<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\PriceLine;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PriceQuote;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Money\Money;

final class PriceCalculator
{
    /**
     * @param  list<string>  $addonSlugs
     *
     * @throws PriceNotAvailable
     */
    public function quote(PriceBook $book, PlanData $plan, array $addonSlugs, string $currency, BillingCycle $cycle): PriceQuote
    {
        $currency = strtoupper($currency);
        $planAmount = $book->amount(Price::TYPE_PLAN, $plan->slug, $currency, $cycle)
            ?? throw PriceNotAvailable::for(Price::TYPE_PLAN, $plan->slug, $currency, $cycle);

        $lines = [new PriceLine(Price::TYPE_PLAN, $plan->slug, $planAmount)];
        $addonSlugs = array_values(array_unique($addonSlugs));
        sort($addonSlugs);

        foreach ($addonSlugs as $slug) {
            if (in_array($slug, $plan->includedAddons, true)) {
                $lines[] = new PriceLine(Price::TYPE_ADDON, $slug, Money::zero($currency), true);

                continue;
            }

            $lines[] = new PriceLine(
                Price::TYPE_ADDON,
                $slug,
                $book->amount(Price::TYPE_ADDON, $slug, $currency, $cycle)
                    ?? throw PriceNotAvailable::for(Price::TYPE_ADDON, $slug, $currency, $cycle),
            );
        }

        $subtotal = Money::sum(...array_map(static fn (PriceLine $line): Money => $line->amount, $lines));

        return new PriceQuote($currency, $cycle, $book->version, $lines, $subtotal, Money::zero($currency), $subtotal);
    }
}
