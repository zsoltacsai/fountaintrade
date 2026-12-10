<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

final readonly class PurchaseReceiptLineData
{
    public function __construct(
        public int $id,
        public int $productId,
        public string $description,
        public string $quantity,
        public int $unitCostNet,
        public int $vatRateBasisPoints,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?int $orderLineId = null,
    ) {}
}
