<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

final readonly class DailySalesRow
{
    public function __construct(
        public string $date,
        public int $count,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
    ) {}
}
