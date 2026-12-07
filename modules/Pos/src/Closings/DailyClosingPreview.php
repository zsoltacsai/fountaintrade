<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\ClosingCashSummary;
use FountainTrade\Pos\Contracts\ManualLineSummary;
use FountainTrade\Pos\Contracts\PaymentBreakdownRow;
use FountainTrade\Pos\Contracts\VatBreakdownRow;

final readonly class DailyClosingPreview
{
    /**
     * @param  list<VatBreakdownRow>  $vatBreakdown
     * @param  list<PaymentBreakdownRow>  $paymentBreakdown
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?int $locationId,
        public string $currencyCode,
        public int $salesCount,
        public int $returnsCount,
        public int $salesNetTotal,
        public int $salesVatTotal,
        public int $salesGrossTotal,
        public int $returnsNetTotal,
        public int $returnsVatTotal,
        public int $returnsGrossTotal,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public array $vatBreakdown,
        public array $paymentBreakdown,
        public ClosingCashSummary $cashSummary,
        public string $timezone,
        public CarbonImmutable $windowStartsAt,
        public CarbonImmutable $windowEndsAt,
        public bool $legacyBoundary = false,
        public ManualLineSummary $manualLines = new ManualLineSummary,
        public ?string $blockedReason = null,
    ) {}
}
