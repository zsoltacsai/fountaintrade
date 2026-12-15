<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

final readonly class InvoiceReport
{
    /**
     * @param  array<string, int>  $otherCurrencies
     */
    public function __construct(
        public int $count,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public int $stornoCount = 0,
        public int $stornoNetTotal = 0,
        public int $stornoVatTotal = 0,
        public int $stornoGrossTotal = 0,
        public array $otherCurrencies = [],
    ) {}
}
