<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class StockLotData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $locationId,
        public int $productId,
        public string $lotNumber,
        public ?string $expiresOn,
        public string $quantity,
    ) {}
}
