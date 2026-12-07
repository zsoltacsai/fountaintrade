<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;

final readonly class DailyClosingData
{
    /**
     * @param  list<VatBreakdownRow>  $vatBreakdown
     * @param  list<PaymentBreakdownRow>  $paymentBreakdown
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public CarbonImmutable $closingDate,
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
        public ?string $note,
        public ?int $actorId,
        public CarbonImmutable $closedAt,
        public string $timezone,
        public CarbonImmutable $windowStartsAt,
        public CarbonImmutable $windowEndsAt,
        public bool $legacyBoundary,
        public ManualLineSummary $manualLines = new ManualLineSummary,
    ) {}
}
