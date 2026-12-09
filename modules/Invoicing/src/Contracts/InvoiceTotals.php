<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final readonly class InvoiceTotals
{
    public function __construct(
        public int $count,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
    ) {}
}
