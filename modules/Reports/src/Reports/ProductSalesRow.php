<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

final readonly class ProductSalesRow
{
    public function __construct(
        public string $description,
        public string $quantity,
        public int $netTotal,
        public int $grossTotal,
    ) {}
}
