<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

final readonly class CashDailySummaryData
{
    /**
     * @param  list<CashSessionSummaryData>  $sessions
     */
    public function __construct(
        public int $sessionCount,
        public int $openSessionCount,
        public int $closedSessionCount,
        public int $openingFloatTotal,
        public int $cashSalesTotal,
        public int $cashInTotal,
        public int $cashOutTotal,
        public int $expectedCashTotal,
        public ?int $countedCashTotal,
        public ?int $differenceTotal,
        public array $sessions,
    ) {}
}
