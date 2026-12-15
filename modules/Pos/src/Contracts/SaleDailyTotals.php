<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class SaleDailyTotals
{
    public function __construct(
        public string $date,
        public int $count,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public string $currencyCode,
    ) {}
}
