<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

final class ProviderMoney
{
    private const array HUNDRED_FOLD = ['HUF', 'ISK', 'TWD', 'UGX'];

    public static function stripeAmount(int $amountMinor, string $currency): int
    {
        return in_array(strtoupper($currency), self::HUNDRED_FOLD, true) ? $amountMinor * 100 : $amountMinor;
    }
}
