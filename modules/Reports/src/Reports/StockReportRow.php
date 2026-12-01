<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

final readonly class StockReportRow
{
    public function __construct(
        public int $locationId,
        public string $locationName,
        public ?string $sku,
        public ?string $productName,
        public string $quantity,
    ) {}
}
