<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final readonly class InvoiceTotals
{
    public function __construct(
        public string $currencyCode,
        public int $count,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public int $stornoCount = 0,
        public int $stornoNetTotal = 0,
        public int $stornoVatTotal = 0,
        public int $stornoGrossTotal = 0,
    ) {}
}
