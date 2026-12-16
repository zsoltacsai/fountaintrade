<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

final readonly class SalesReport
{
    /**
     * @param  list<DailySalesRow>  $daily
     * @param  list<ProductSalesRow>  $topProducts
     * @param  array<string, int>  $otherCurrencies
     */
    public function __construct(
        public int $count,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public array $daily,
        public array $topProducts,
        public array $otherCurrencies = [],
        public int $returnsCount = 0,
        public int $returnsNetTotal = 0,
        public int $returnsVatTotal = 0,
        public int $returnsGrossTotal = 0,
    ) {}
}
