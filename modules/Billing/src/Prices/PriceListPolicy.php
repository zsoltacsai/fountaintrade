<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Money\Currency;

final class PriceListPolicy
{
    public function endingIsValid(string $itemType, BillingCycle $cycle, string $currency, int $minor): bool
    {
        if ($minor === 0) {
            return true;
        }

        $currency = Currency::of($currency);

        if ($itemType === Price::TYPE_PLAN && $cycle === BillingCycle::Monthly) {
            return $currency->isZeroDecimal() ? $minor % 1000 === 990 : $minor % 100 === 90;
        }

        return $minor % (10 ** $currency->fractionDigits) === 0;
    }
}
