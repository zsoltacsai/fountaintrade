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
        public int $returnsCount = 0,
        public int $returnsNetTotal = 0,
        public int $returnsVatTotal = 0,
        public int $returnsGrossTotal = 0,
    ) {}
}
