<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

final readonly class PricedLine
{
    public function __construct(
        public string $unitPrice,
        public string $priceBasis,
        public string $vatRateCode,
        public bool $manualPrice,
        public bool $priceMismatch,
    ) {}
}
