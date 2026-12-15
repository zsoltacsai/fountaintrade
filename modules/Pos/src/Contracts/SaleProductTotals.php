<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class SaleProductTotals
{
    public function __construct(
        public string $description,
        public string $quantity,
        public int $netTotal,
        public int $grossTotal,
        public string $currencyCode,
    ) {}
}
