<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use FountainTrade\Core\Contracts\Money\Money;

final readonly class VatSummary
{
    /**
     * @param  list<VatBreakdown>  $lines
     * @param  list<VatRateSummary>  $byRate
     */
    public function __construct(
        public array $lines,
        public array $byRate,
        public Money $totalNet,
        public Money $totalVat,
        public Money $totalGross,
    ) {}
}
