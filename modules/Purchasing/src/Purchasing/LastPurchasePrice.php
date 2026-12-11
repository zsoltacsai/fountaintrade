<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use Carbon\CarbonImmutable;

final readonly class LastPurchasePrice
{
    public function __construct(
        public int $productId,
        public int $unitCostNet,
        public int $vatRateBasisPoints,
        public string $currencyCode,
        public int $receiptId,
        public ?int $supplierId,
        public ?string $supplierName,
        public CarbonImmutable $receivedAt,
        public bool $fromRequestedSupplier,
    ) {}
}
