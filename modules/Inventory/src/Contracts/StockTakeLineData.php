<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class StockTakeLineData
{
    public function __construct(
        public int $productId,
        public string $expectedQuantity,
        public string $countedQuantity,
        public string $variance,
        public ?string $appliedVariance,
        public ?int $movementId,
    ) {}
}
