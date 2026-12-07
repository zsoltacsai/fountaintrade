<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Events;

use Carbon\CarbonImmutable;

final readonly class LowStockReached
{
    public function __construct(
        public int $tenantId,
        public int $locationId,
        public int $productId,
        public string $quantity,
        public string $minQuantity,
        public CarbonImmutable $occurredAt,
    ) {}
}
