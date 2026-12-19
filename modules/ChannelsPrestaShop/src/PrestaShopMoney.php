<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use FountainTrade\Core\Contracts\Money\Currency;
use Throwable;

final class PrestaShopMoney
{
    public static function amount(int $minor, string $currency): ?string
    {
        try {
            $digits = Currency::of($currency)->fractionDigits;

            return (string) BigDecimal::of($minor)->dividedBy(BigDecimal::of(10)->power($digits), $digits, RoundingMode::HalfUp);
        } catch (Throwable) {
            return null;
        }
    }

    public static function minor(mixed $amount, string $currency): ?int
    {
        if (! is_string($amount)) {
            return null;
        }

        try {
            return BigDecimal::of($amount)->multipliedBy(BigDecimal::of(10)->power(Currency::of($currency)->fractionDigits))->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (Throwable) {
            return null;
        }
    }
}
