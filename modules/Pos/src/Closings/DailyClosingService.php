<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashDailySummaryData;
use FountainTrade\Cash\Contracts\CashSessionSummaryData;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Pos\Contracts\ClosingCashSessionSummary;
use FountainTrade\Pos\Contracts\ClosingCashSummary;
use FountainTrade\Pos\Contracts\DailyClosingData;
use FountainTrade\Pos\Contracts\InvalidDailyClosing;
use FountainTrade\Pos\Contracts\ManualLineSummary;
use FountainTrade\Pos\Contracts\PaymentBreakdownRow;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\VatBreakdownRow;
use FountainTrade\Pos\Events\DailyClosingCreated;
use FountainTrade\Pos\Models\DailyClosing;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleReturn;
use FountainTrade\Pos\Sales\AmountLimit;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class DailyClosingService
{
    public function __construct(
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private LocationDirectory $locations,
        private CashBook $cash,
        private ClosingWindowResolver $windows,
        private ClosingLock $closing,
    ) {}

    public function preview(CarbonImmutable $from, CarbonImmutable $to, ?int $locationId = null): DailyClosingPreview
    {
        [$tenantId, $currencyCode] = $this->resolveTenant($locationId);

        $blockedReason = null;

        if ($from->toDateString() === $to->toDateString()) {
            try {
                $window = $this->windows->forClosing($tenantId, $from, self::scopeKey($locationId));
            } catch (InvalidDailyClosing $exception) {
                $plain = $this->windows->forRange($tenantId, $from, $to);
                $window = new ClosingWindow($plain->timezone, $plain->startsAt, $plain->startsAt);
                $blockedReason = $exception->reason;
            }
        } else {
            $window = $this->windows->forRange($tenantId, $from, $to);
        }

        return $this->report($window, $from, $to, $locationId, $currencyCode, $blockedReason);
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function resolveTenant(?int $locationId): array
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        if ($tenant === null) {
            throw InvalidDailyClosing::unknownTenant();
        }

        if ($locationId !== null && $this->locations->find($locationId) === null) {
            throw InvalidDailyClosing::unknownLocation();
        }

        return [$tenantId, $tenant->summary->currencyCode];
    }

    public function today(): CarbonImmutable
    {
        return $this->windows->today((int) ($this->tenantContext->currentTenantId() ?? 0));
    }

    public static function scopeKey(?int $locationId): string
    {
        return $locationId === null ? 'all' : 'loc:'.$locationId;
    }

    private function report(ClosingWindow $window, CarbonImmutable $from, CarbonImmutable $to, ?int $locationId, string $currencyCode, ?string $blockedReason = null): DailyClosingPreview
    {
        $salesQuery = Sale::query()
            ->with('lines')
            ->where('completed_at', '>=', $window->startsAt)
            ->where('completed_at', '<', $window->endsAt)
            ->orderBy('id');

        $returnsQuery = SaleReturn::query()
            ->with('lines')
            ->where('returned_at', '>=', $window->startsAt)
            ->where('returned_at', '<', $window->endsAt)
            ->orderBy('id');

        if ($locationId !== null) {
            $salesQuery->where('location_id', $locationId);
            $returnsQuery->where('location_id', $locationId);
        }

        $sales = $salesQuery->get();
        $returns = $returnsQuery->get();

        /** @var array<int, array{sales_net: int, sales_vat: int, sales_gross: int, returns_net: int, returns_vat: int, returns_gross: int}> $vatMap */
        $vatMap = [];

        /** @var array<string, array{sales_count: int, sales_gross: int, returns_count: int, returns_gross: int, sales_rounding: int, returns_rounding: int}> $paymentMap */
        $paymentMap = [];

        foreach (PaymentMethod::cases() as $method) {
            $paymentMap[$method->value] = [
                'sales_count' => 0,
                'sales_gross' => 0,
                'returns_count' => 0,
                'returns_gross' => 0,
                'sales_rounding' => 0,
                'returns_rounding' => 0,
            ];
        }

        $manualSalesCount = 0;
        $manualSalesGross = 0;
        $manualReturnsCount = 0;
        $manualReturnsGross = 0;
        $salesNetTotal = 0;
        $salesVatTotal = 0;
        $salesGrossTotal = 0;

        foreach ($sales as $sale) {
            $salesNetTotal += $sale->net_total;
            $salesVatTotal += $sale->vat_total;
            $salesGrossTotal += $sale->gross_total;

            $methodKey = $sale->payment_method->value;
            $paymentMap[$methodKey] ??= [
                'sales_count' => 0,
                'sales_gross' => 0,
                'returns_count' => 0,
                'returns_gross' => 0,
                'sales_rounding' => 0,
                'returns_rounding' => 0,
            ];
            $paymentMap[$methodKey]['sales_count']++;
            $paymentMap[$methodKey]['sales_gross'] += $sale->gross_total;
            $paymentMap[$methodKey]['sales_rounding'] += $sale->rounding_total;

            foreach ($sale->lines as $line) {
                if ($line->is_manual) {
                    $manualSalesCount++;
                    $manualSalesGross += $line->gross_total;
                }

                $rate = $line->vat_rate_basis_points;
                $vatMap[$rate] ??= [
                    'sales_net' => 0,
                    'sales_vat' => 0,
                    'sales_gross' => 0,
                    'returns_net' => 0,
                    'returns_vat' => 0,
                    'returns_gross' => 0,
                ];
                $vatMap[$rate]['sales_net'] += $line->net_total;
                $vatMap[$rate]['sales_vat'] += $line->vat_total;
                $vatMap[$rate]['sales_gross'] += $line->gross_total;
            }
        }

        $returnsNetTotal = 0;
        $returnsVatTotal = 0;
        $returnsGrossTotal = 0;

        foreach ($returns as $return) {
            $returnsNetTotal += $return->net_total;
            $returnsVatTotal += $return->vat_total;
            $returnsGrossTotal += $return->gross_total;

            $methodKey = $return->refund_method->value;
            $paymentMap[$methodKey] ??= [
                'sales_count' => 0,
                'sales_gross' => 0,
                'returns_count' => 0,
                'returns_gross' => 0,
                'sales_rounding' => 0,
                'returns_rounding' => 0,
            ];
            $paymentMap[$methodKey]['returns_count']++;
            $paymentMap[$methodKey]['returns_gross'] += $return->gross_total;
            $paymentMap[$methodKey]['returns_rounding'] += $return->rounding_total;

            foreach ($return->lines as $line) {
                if ($line->is_manual) {
                    $manualReturnsCount++;
                    $manualReturnsGross += $line->gross_total;
                }

                $rate = $line->vat_rate_basis_points;
                $vatMap[$rate] ??= [
                    'sales_net' => 0,
                    'sales_vat' => 0,
                    'sales_gross' => 0,
                    'returns_net' => 0,
                    'returns_vat' => 0,
                    'returns_gross' => 0,
                ];
                $vatMap[$rate]['returns_net'] += $line->net_total;
                $vatMap[$rate]['returns_vat'] += $line->vat_total;
                $vatMap[$rate]['returns_gross'] += $line->gross_total;
            }
        }

        krsort($vatMap);

        $vatBreakdown = [];

        foreach ($vatMap as $rate => $totals) {
            $vatBreakdown[] = new VatBreakdownRow(
                vatRateBasisPoints: $rate,
                salesNet: $totals['sales_net'],
                salesVat: $totals['sales_vat'],
                salesGross: $totals['sales_gross'],
                returnsNet: $totals['returns_net'],
                returnsVat: $totals['returns_vat'],
                returnsGross: $totals['returns_gross'],
                net: $totals['sales_net'] - $totals['returns_net'],
                vat: $totals['sales_vat'] - $totals['returns_vat'],
                gross: $totals['sales_gross'] - $totals['returns_gross'],
            );
        }

        $paymentBreakdown = [];

        foreach (PaymentMethod::cases() as $method) {
            $totals = $paymentMap[$method->value] ?? [
                'sales_count' => 0,
                'sales_gross' => 0,
                'returns_count' => 0,
                'returns_gross' => 0,
                'sales_rounding' => 0,
                'returns_rounding' => 0,
            ];
            $paymentBreakdown[] = new PaymentBreakdownRow(
                paymentMethod: $method,
                salesCount: $totals['sales_count'],
                salesGross: $totals['sales_gross'],
                returnsCount: $totals['returns_count'],
                returnsGross: $totals['returns_gross'],
                netGross: $totals['sales_gross'] - $totals['returns_gross'],
                salesRounding: $totals['sales_rounding'],
                returnsRounding: $totals['returns_rounding'],
            );
        }

        $cashSummary = $window->isEmpty()
            ? $this->emptyCashSummary()
            : $this->mapCashSummary($this->cash->windowSummary($window->startsAt, $window->endsAt, $locationId));

        return new DailyClosingPreview(
            from: $from->startOfDay(),
            to: $to->endOfDay(),
            locationId: $locationId,
            currencyCode: $currencyCode,
            salesCount: $sales->count(),
            returnsCount: $returns->count(),
            salesNetTotal: $salesNetTotal,
            salesVatTotal: $salesVatTotal,
            salesGrossTotal: $salesGrossTotal,
            returnsNetTotal: $returnsNetTotal,
            returnsVatTotal: $returnsVatTotal,
            returnsGrossTotal: $returnsGrossTotal,
            netTotal: $salesNetTotal - $returnsNetTotal,
            vatTotal: $salesVatTotal - $returnsVatTotal,
            grossTotal: $salesGrossTotal - $returnsGrossTotal,
            vatBreakdown: $vatBreakdown,
            paymentBreakdown: $paymentBreakdown,
            cashSummary: $cashSummary,
            timezone: $window->timezone,
            windowStartsAt: $window->startsAt,
            windowEndsAt: $window->endsAt,
            legacyBoundary: $window->legacy,
            manualLines: new ManualLineSummary($manualSalesCount, $manualSalesGross, $manualReturnsCount, $manualReturnsGross),
            blockedReason: $blockedReason,
        );
    }

    public function close(
        CarbonImmutable $date,
        ?int $locationId,
        ?string $note,
        ?int $actorId,
    ): DailyClosingData {
        [$tenantId, $currencyCode] = $this->resolveTenant($locationId);

        $closingDate = $date->toDateString();

        if ($closingDate >= $this->windows->today($tenantId)->toDateString()) {
            throw InvalidDailyClosing::dayNotFinished();
        }

        $scopeKey = self::scopeKey($locationId);
        $connection = DB::connection();

        try {
            $closing = $this->withScopeLock($tenantId, $scopeKey, fn (): DailyClosing => $connection->transaction(function () use (
                $connection,
                $tenantId,
                $currencyCode,
                $date,
                $closingDate,
                $locationId,
                $scopeKey,
                $note,
                $actorId,
            ): DailyClosing {
                $this->closing->exclusive();

                $exists = DailyClosing::query()
                    ->whereDate('closing_date', $closingDate)
                    ->where('scope_key', $scopeKey)
                    ->lockForUpdate()
                    ->exists();

                if ($exists) {
                    throw InvalidDailyClosing::alreadyClosed();
                }

                $window = $this->windows->forClosing($tenantId, $date, $scopeKey);
                $preview = $this->report($window, $date, $date, $locationId, $currencyCode);

                foreach ([$preview->salesNetTotal, $preview->salesVatTotal, $preview->salesGrossTotal, $preview->returnsNetTotal, $preview->returnsVatTotal, $preview->returnsGrossTotal, $preview->netTotal, $preview->vatTotal, $preview->grossTotal] as $total) {
                    if (abs($total) > AmountLimit::MAX_MINOR) {
                        throw InvalidDailyClosing::amountOutOfRange();
                    }
                }

                $closing = DailyClosing::query()->create([
                    'closing_date' => $closingDate,
                    'location_id' => $locationId,
                    'scope_key' => $scopeKey,
                    'currency_code' => $preview->currencyCode,
                    'sales_count' => $preview->salesCount,
                    'returns_count' => $preview->returnsCount,
                    'sales_net_total' => $preview->salesNetTotal,
                    'sales_vat_total' => $preview->salesVatTotal,
                    'sales_gross_total' => $preview->salesGrossTotal,
                    'returns_net_total' => $preview->returnsNetTotal,
                    'returns_vat_total' => $preview->returnsVatTotal,
                    'returns_gross_total' => $preview->returnsGrossTotal,
                    'net_total' => $preview->netTotal,
                    'vat_total' => $preview->vatTotal,
                    'gross_total' => $preview->grossTotal,
                    'vat_breakdown' => array_map(static fn (VatBreakdownRow $row): array => [
                        'vat_rate_bp' => $row->vatRateBasisPoints,
                        'sales_net' => $row->salesNet,
                        'sales_vat' => $row->salesVat,
                        'sales_gross' => $row->salesGross,
                        'returns_net' => $row->returnsNet,
                        'returns_vat' => $row->returnsVat,
                        'returns_gross' => $row->returnsGross,
                        'net' => $row->net,
                        'vat' => $row->vat,
                        'gross' => $row->gross,
                    ], $preview->vatBreakdown),
                    'payment_breakdown' => array_map(static fn (PaymentBreakdownRow $row): array => [
                        'payment_method' => $row->paymentMethod->value,
                        'sales_count' => $row->salesCount,
                        'sales_gross' => $row->salesGross,
                        'returns_count' => $row->returnsCount,
                        'returns_gross' => $row->returnsGross,
                        'net_gross' => $row->netGross,
                        'sales_rounding' => $row->salesRounding,
                        'returns_rounding' => $row->returnsRounding,
                    ], $preview->paymentBreakdown),
                    'cash_summary' => [
                        'session_count' => $preview->cashSummary->sessionCount,
                        'open_session_count' => $preview->cashSummary->openSessionCount,
                        'closed_session_count' => $preview->cashSummary->closedSessionCount,
                        'opening_float_total' => $preview->cashSummary->openingFloatTotal,
                        'cash_sales_total' => $preview->cashSummary->cashSalesTotal,
                        'cash_in_total' => $preview->cashSummary->cashInTotal,
                        'cash_out_total' => $preview->cashSummary->cashOutTotal,
                        'expected_cash_total' => $preview->cashSummary->expectedCashTotal,
                        'counted_cash_total' => $preview->cashSummary->countedCashTotal,
                        'difference_total' => $preview->cashSummary->differenceTotal,
                        'sessions' => array_map(static fn (ClosingCashSessionSummary $session): array => [
                            'session_id' => $session->sessionId,
                            'register_id' => $session->registerId,
                            'register_name' => $session->registerName,
                            'location_id' => $session->locationId,
                            'status' => $session->status,
                            'opening_float' => $session->openingFloat,
                            'expected_cash' => $session->expectedCash,
                            'counted_cash' => $session->countedCash,
                            'difference' => $session->difference,
                        ], $preview->cashSummary->sessions),
                    ],
                    'manual_summary' => [
                        'sales_line_count' => $preview->manualLines->salesLineCount,
                        'sales_gross' => $preview->manualLines->salesGross,
                        'returns_line_count' => $preview->manualLines->returnsLineCount,
                        'returns_gross' => $preview->manualLines->returnsGross,
                    ],
                    'note' => $note,
                    'actor_id' => $actorId,
                    'closed_at' => now(),
                    'timezone' => $window->timezone,
                    'window_starts_at' => $window->startsAt,
                    'window_ends_at' => $window->endsAt,
                ]);

                $connection->afterCommit(static fn () => event(new DailyClosingCreated(
                    tenantId: $closing->tenant_id,
                    closingId: $closing->id,
                    closingDate: $closing->closing_date->toImmutable(),
                    locationId: $closing->location_id,
                    currencyCode: $closing->currency_code,
                    salesCount: $closing->sales_count,
                    returnsCount: $closing->returns_count,
                    netTotal: $closing->net_total,
                    vatTotal: $closing->vat_total,
                    grossTotal: $closing->gross_total,
                    actorId: $closing->actor_id,
                    occurredAt: $closing->closed_at->toImmutable(),
                )));

                return $closing;
            }));
        } catch (UniqueConstraintViolationException) {
            throw InvalidDailyClosing::alreadyClosed();
        }

        return $closing->toData();
    }

    private function emptyCashSummary(): ClosingCashSummary
    {
        return new ClosingCashSummary(
            sessionCount: 0,
            openSessionCount: 0,
            closedSessionCount: 0,
            openingFloatTotal: 0,
            cashSalesTotal: 0,
            cashInTotal: 0,
            cashOutTotal: 0,
            expectedCashTotal: 0,
            countedCashTotal: null,
            differenceTotal: null,
            sessions: [],
        );
    }

    /**
     * @param  Closure(): DailyClosing  $callback
     */
    private function withScopeLock(int $tenantId, string $scopeKey, Closure $callback): DailyClosing
    {
        try {
            return Cache::lock('pos:closing:'.$tenantId.':'.$scopeKey, 30)->block(5, $callback);
        } catch (LockTimeoutException) {
            throw InvalidDailyClosing::closingInProgress();
        }
    }

    private function mapCashSummary(CashDailySummaryData $summary): ClosingCashSummary
    {
        return new ClosingCashSummary(
            sessionCount: $summary->sessionCount,
            openSessionCount: $summary->openSessionCount,
            closedSessionCount: $summary->closedSessionCount,
            openingFloatTotal: $summary->openingFloatTotal,
            cashSalesTotal: $summary->cashSalesTotal,
            cashInTotal: $summary->cashInTotal,
            cashOutTotal: $summary->cashOutTotal,
            expectedCashTotal: $summary->expectedCashTotal,
            countedCashTotal: $summary->countedCashTotal,
            differenceTotal: $summary->differenceTotal,
            sessions: array_map(static fn (CashSessionSummaryData $session): ClosingCashSessionSummary => new ClosingCashSessionSummary(
                sessionId: $session->sessionId,
                registerId: $session->registerId,
                registerName: $session->registerName,
                locationId: $session->locationId,
                status: $session->status->value,
                openingFloat: $session->openingFloat,
                expectedCash: $session->expectedCash,
                countedCash: $session->countedCash,
                difference: $session->difference,
            ), $summary->sessions),
        );
    }
}
