<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

use Carbon\CarbonImmutable;

final readonly class PurchaseReportRow
{
    public function __construct(
        public int $id,
        public ?string $supplierName,
        public CarbonImmutable $receivedAt,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
    ) {}
}
