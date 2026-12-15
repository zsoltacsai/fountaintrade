<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class SaleWindowTotals
{
    public function __construct(
        public int $window,
        public string $currencyCode,
        public int $count,
        public int $grossTotal,
    ) {}
}
