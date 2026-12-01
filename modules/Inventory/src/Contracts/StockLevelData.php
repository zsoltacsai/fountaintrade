<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use Carbon\CarbonImmutable;

final readonly class StockLevelData
{
    public function __construct(
        public int $tenantId,
        public int $locationId,
        public int $productId,
        public string $quantity,
        public ?CarbonImmutable $updatedAt,
    ) {}
}
