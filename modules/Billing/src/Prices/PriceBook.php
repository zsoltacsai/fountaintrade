<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class PriceBook
{
    /**
     * @param  array<string, int>  $amounts
     */
    public function __construct(
        public int $version,
        private array $amounts,
    ) {}

    public static function key(string $itemType, string $slug, string $currency, BillingCycle $cycle): string
    {
        return implode('|', [$itemType, $slug, strtoupper($currency), $cycle->value]);
    }

    public function amount(string $itemType, string $slug, string $currency, BillingCycle $cycle): ?Money
    {
        $minor = $this->amounts[self::key($itemType, $slug, $currency, $cycle)] ?? null;

        return $minor === null ? null : Money::ofMinor($minor, $currency);
    }

    public function hasCurrency(string $currency): bool
    {
        $suffix = '|'.strtoupper($currency).'|';

        foreach (array_keys($this->amounts) as $key) {
            if (str_contains($key, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
