<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class SaleLineData
{
    public function __construct(
        public int $id,
        public ?int $productId,
        public string $description,
        public string $quantity,
        public int $unitPriceNet,
        public int $vatRateBasisPoints,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
    ) {}
}
