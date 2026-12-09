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

    public static function fromStripe(int $amount, string $currency): ?int
    {
        if (! in_array(strtoupper($currency), self::HUNDRED_FOLD, true)) {
            return $amount;
        }

        return $amount % 100 === 0 ? intdiv($amount, 100) : null;
    }
}
