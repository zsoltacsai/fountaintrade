<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class StockTransferLineInput
{
    public function __construct(
        public int $productId,
        public string $quantity,
    ) {}
}
