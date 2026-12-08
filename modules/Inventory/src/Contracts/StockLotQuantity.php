<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class StockLotQuantity
{
    public function __construct(
        public string $lotNumber,
        public ?string $expiresOn,
        public string $quantity,
    ) {}
}
