<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class OrderLineSummary
{
    public function __construct(
        public string $kind,
        public ?string $sku,
        public string $name,
        public string $quantity,
        public int $lineGrossMinor,
        public ?int $vatRateBasisPoints,
        public ?int $productId,
    ) {}
}
