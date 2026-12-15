<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

final readonly class PurchaseReport
{
    /**
     * @param  list<PurchaseReportRow>  $rows
     * @param  array<string, int>  $otherCurrencies
     */
    public function __construct(
        public int $count,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public array $rows,
        public array $otherCurrencies = [],
    ) {}
}
