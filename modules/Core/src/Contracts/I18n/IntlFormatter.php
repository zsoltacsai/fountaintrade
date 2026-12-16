<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

use DateTimeInterface;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;

interface IntlFormatter
{
    public function formatNumber(
        int|float|string $value,
        ?string $locale = null,
        ?int $minFractionDigits = null,
        ?int $maxFractionDigits = null,
    ): string;

    public function formatQuantity(int|float|string $value, ?string $locale = null): string;

    public function formatCurrency(Money $money, ?string $locale = null): string;

    public function formatCurrencyMinor(int $minorAmount, Currency|string $currency, ?string $locale = null): string;

    public function formatDate(
        DateTimeInterface|string $date,
        ?string $locale = null,
        ?string $timezone = null,
        IntlDateStyle $dateStyle = IntlDateStyle::Medium,
    ): string;

    public function formatDateTime(
        DateTimeInterface|string $dateTime,
        ?string $locale = null,
        ?string $timezone = null,
        IntlDateStyle $dateStyle = IntlDateStyle::Medium,
        IntlDateStyle $timeStyle = IntlDateStyle::Short,
    ): string;
}
