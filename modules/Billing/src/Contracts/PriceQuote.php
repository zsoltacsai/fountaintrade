<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use FountainTrade\Core\Contracts\Money\Money;

final readonly class PriceQuote
{
    /**
     * @param  list<PriceLine>  $lines
     */
    public function __construct(
        public string $currency,
        public BillingCycle $cycle,
        public int $priceVersion,
        public array $lines,
        public Money $subtotal,
        public Money $discount,
        public Money $total,
    ) {}
}
