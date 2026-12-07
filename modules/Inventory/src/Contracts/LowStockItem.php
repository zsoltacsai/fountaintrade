<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class LowStockItem
{
    public function __construct(
        public int $locationId,
        public int $productId,
        public string $quantity,
        public string $minQuantity,
        public string $shortage,
        public ?string $averageDailyOutflow,
        public ?float $daysOfCover,
    ) {}
}
