<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class StockTransferLineData
{
    public function __construct(
        public int $productId,
        public string $quantity,
        public int $outMovementId,
        public int $inMovementId,
    ) {}
}
