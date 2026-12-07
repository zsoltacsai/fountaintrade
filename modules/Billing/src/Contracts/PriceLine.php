<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use FountainTrade\Core\Contracts\Money\Money;

final readonly class PriceLine
{
    public function __construct(
        public string $itemType,
        public string $slug,
        public Money $amount,
        public bool $included = false,
    ) {}
}
