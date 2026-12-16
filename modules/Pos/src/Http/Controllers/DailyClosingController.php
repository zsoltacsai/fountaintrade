<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Pos\Closings\DailyClosingPreview;
use FountainTrade\Pos\Closings\DailyClosingService;
use FountainTrade\Pos\Contracts\ClosingCashSessionSummary;
use FountainTrade\Pos\Contracts\ClosingCashSummary;
use FountainTrade\Pos\Contracts\DailyClosingData;
use FountainTrade\Pos\Contracts\DailyClosingDirectory;
use FountainTrade\Pos\Contracts\InvalidDailyClosing;
use FountainTrade\Pos\Contracts\ManualLineSummary;
use FountainTrade\Pos\Contracts\PaymentBreakdownRow;
use FountainTrade\Pos\Contracts\VatBreakdownRow;
use FountainTrade\Pos\Http\Requests\DailyClosingFilterRequest;
use FountainTrade\Pos\Http\Requests\StoreDailyClosingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class DailyClosingController
{
    private const int MAX_PREVIEW_DAYS = 93;

    public function __construct(
        private DailyClosingService $service,
        private DailyClosingDirectory $closings,
        private LocationDirectory $locations,
        private IntlFormatter $intl,
        private TenantTimezone $timezones,
    ) {}

    public function index(DailyClosingFilterRequest $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.closings.view');

        /** @var array{date?: string|null, from?: string|null, to?: string|null, location_id?: int|string|null} $validated */
        $validated = $request->validated();

        $today = $this->service->today();
        $from = isset($validated['from'])
            ? CarbonImmutable::parse($validated['from'])
            : (isset($validated['date']) ? CarbonImmutable::parse($validated['date']) : $today);
        $to = isset($validated['to'])
            ? CarbonImmutable::parse($validated['to'])
            : (isset($validated['date']) ? CarbonImmutable::parse($validated['date']) : $from);
        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;

        if ($to->lessThan($from) || $from->diffInDays($to) > self::MAX_PREVIEW_DAYS) {
            throw ValidationException::withMessages(['to' => __('pos::pos.errors.preview_range_too_long', ['days' => self::MAX_PREVIEW_DAYS])]);
        }

        try {
            $preview = $this->service->preview($from, $to, $locationId);
        } catch (InvalidDailyClosing $exception) {
            throw ValidationException::withMessages([
                'location_id' => $this->closingErrorMessage($exception->reason),
            ]);
        }

        $locale = app()->getLocale();
        $timezone = $this->timezones->current();
        $locations = $this->locations->all();
        usort($locations, static fn (LocationData $a, LocationData $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);

        $locationNames = [];

        foreach ($locations as $location) {
            $locationNames[$location->id] = $location->name;
        }

        $payload = [
            'filters' => [
                'date' => $from->isSameDay($to) ? $from->toDateString() : '',
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'location_id' => $locationId,
            ],
            'locations' => array_map(static fn (LocationData $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
            ], $locations),
            'last_finished_date' => $today->subDay()->toDateString(),
            'preview' => $this->serializePreview($preview, $locale),
            'closings' => array_map(
                fn (DailyClosingData $closing): array => $this->serializeClosing($closing, $locationNames, $locale, $timezone),
                $this->closings->recent(30),
            ),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('pos/Closings', [
            ...$payload,
            'canManageClosings' => Gate::allows('pos.closings.manage'),
        ]);
    }

    public function store(StoreDailyClosingRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('pos.closings.manage');

        /** @var array{date?: string|null, location_id?: int|string|null, note?: string|null} $validated */
        $validated = $request->validated();

        $date = isset($validated['date']) ? CarbonImmutable::parse($validated['date']) : $this->service->today()->subDay();
        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;

        try {
            $closing = $this->service->close(
                date: $date,
                locationId: $locationId,
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
            );
        } catch (InvalidDailyClosing $exception) {
            throw ValidationException::withMessages([
                $exception->reason === 'unknown_location' ? 'location_id' : 'date' => $this->closingErrorMessage($exception->reason),
            ]);
        }

        $locale = app()->getLocale();
        $locationNames = [];

        foreach ($this->locations->all() as $location) {
            $locationNames[$location->id] = $location->name;
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'closing' => $this->serializeClosing($closing, $locationNames, $locale, $this->timezones->current()),
            ], 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('pos::pos.closings.created', ['date' => $closing->closingDate->toDateString()]),
        ]);

        return redirect()->route('pos.closings.index', array_filter([
            'date' => $closing->closingDate->toDateString(),
            'location_id' => $locationId,
        ]));
    }

    public function show(Request $request, int $closing): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.closings.view');

        $closingData = $this->closings->find($closing);

        if ($closingData === null) {
            abort(404);
        }

        $locale = app()->getLocale();
        $locationNames = [];

        foreach ($this->locations->all() as $location) {
            $locationNames[$location->id] = $location->name;
        }

        $payload = [
            'closing' => $this->serializeClosing($closingData, $locationNames, $locale, $this->timezones->current()),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('pos/ClosingShow', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePreview(DailyClosingPreview $preview, string $locale): array
    {
        return [
            'window' => $this->serializeWindow($preview->timezone, $preview->windowStartsAt, $preview->windowEndsAt, $preview->legacyBoundary, $locale),
            'manual_lines' => $this->serializeManualLines($preview->manualLines, $preview->currencyCode, $locale),
            'warning' => $preview->blockedReason === null ? null : $this->closingErrorMessage($preview->blockedReason),
            ...$this->serializeReportData(
                currency: $preview->currencyCode,
                salesCount: $preview->salesCount,
                returnsCount: $preview->returnsCount,
                salesNetTotal: $preview->salesNetTotal,
                salesVatTotal: $preview->salesVatTotal,
                salesGrossTotal: $preview->salesGrossTotal,
                returnsNetTotal: $preview->returnsNetTotal,
                returnsVatTotal: $preview->returnsVatTotal,
                returnsGrossTotal: $preview->returnsGrossTotal,
                netTotal: $preview->netTotal,
                vatTotal: $preview->vatTotal,
                grossTotal: $preview->grossTotal,
                vatBreakdown: $preview->vatBreakdown,
                paymentBreakdown: $preview->paymentBreakdown,
                cashSummary: $preview->cashSummary,
                locale: $locale,
            ),
        ];
    }

    /**
     * @return array<string, int|string>
     */
    private function serializeManualLines(ManualLineSummary $manual, string $currency, string $locale): array
    {
        return [
            'sales_line_count' => $manual->salesLineCount,
            'sales_gross_formatted' => Money::ofMinor($manual->salesGross, $currency)->format($locale),
            'returns_line_count' => $manual->returnsLineCount,
            'returns_gross_formatted' => Money::ofMinor($manual->returnsGross, $currency)->format($locale),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeWindow(string $timezone, CarbonImmutable $startsAt, CarbonImmutable $endsAt, bool $legacy, string $locale): array
    {
        return [
            'timezone' => $timezone,
            'legacy_utc_boundary' => $legacy,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
            'starts_at_formatted' => $this->intl->formatDateTime($startsAt, $locale, $timezone),
            'ends_at_formatted' => $this->intl->formatDateTime($endsAt, $locale, $timezone),
        ];
    }

    /**
     * @param  array<int, string>  $locationNames
     * @return array<string, mixed>
     */
    private function serializeClosing(DailyClosingData $closing, array $locationNames, string $locale, string $timezone): array
    {
        return [
            'id' => $closing->id,
            'closing_date' => $closing->closingDate->toDateString(),
            'location_id' => $closing->locationId,
            'location_name' => $closing->locationId === null
                ? __('pos::pos.closings.all_locations')
                : ($locationNames[$closing->locationId] ?? '#'.$closing->locationId),
            'note' => $closing->note,
            'closed_at' => $closing->closedAt->toIso8601String(),
            'closed_at_formatted' => $this->intl->formatDateTime($closing->closedAt, $locale, $timezone),
            'window' => $this->serializeWindow($closing->timezone, $closing->windowStartsAt, $closing->windowEndsAt, $closing->legacyBoundary, $locale),
            'manual_lines' => $this->serializeManualLines($closing->manualLines, $closing->currencyCode, $locale),
            ...$this->serializeReportData(
                currency: $closing->currencyCode,
                salesCount: $closing->salesCount,
                returnsCount: $closing->returnsCount,
                salesNetTotal: $closing->salesNetTotal,
                salesVatTotal: $closing->salesVatTotal,
                salesGrossTotal: $closing->salesGrossTotal,
                returnsNetTotal: $closing->returnsNetTotal,
                returnsVatTotal: $closing->returnsVatTotal,
                returnsGrossTotal: $closing->returnsGrossTotal,
                netTotal: $closing->netTotal,
                vatTotal: $closing->vatTotal,
                grossTotal: $closing->grossTotal,
                vatBreakdown: $closing->vatBreakdown,
                paymentBreakdown: $closing->paymentBreakdown,
                cashSummary: $closing->cashSummary,
                locale: $locale,
            ),
        ];
    }

    /**
     * @param  list<VatBreakdownRow>  $vatBreakdown
     * @param  list<PaymentBreakdownRow>  $paymentBreakdown
     * @return array<string, mixed>
     */
    private function serializeReportData(
        string $currency,
        int $salesCount,
        int $returnsCount,
        int $salesNetTotal,
        int $salesVatTotal,
        int $salesGrossTotal,
        int $returnsNetTotal,
        int $returnsVatTotal,
        int $returnsGrossTotal,
        int $netTotal,
        int $vatTotal,
        int $grossTotal,
        array $vatBreakdown,
        array $paymentBreakdown,
        ClosingCashSummary $cashSummary,
        string $locale,
    ): array {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $currency)->format($locale);

        return [
            'currency' => $currency,
            'sales_count' => $salesCount,
            'returns_count' => $returnsCount,
            'sales_net_total' => $salesNetTotal,
            'sales_vat_total' => $salesVatTotal,
            'sales_gross_total' => $salesGrossTotal,
            'returns_net_total' => $returnsNetTotal,
            'returns_vat_total' => $returnsVatTotal,
            'returns_gross_total' => $returnsGrossTotal,
            'net_total' => $netTotal,
            'vat_total' => $vatTotal,
            'gross_total' => $grossTotal,
            'sales_net_total_formatted' => $money($salesNetTotal),
            'sales_vat_total_formatted' => $money($salesVatTotal),
            'sales_gross_total_formatted' => $money($salesGrossTotal),
            'returns_net_total_formatted' => $money($returnsNetTotal),
            'returns_vat_total_formatted' => $money($returnsVatTotal),
            'returns_gross_total_formatted' => $money($returnsGrossTotal),
            'net_total_formatted' => $money($netTotal),
            'vat_total_formatted' => $money($vatTotal),
            'gross_total_formatted' => $money($grossTotal),
            'vat_breakdown' => array_map(static fn (VatBreakdownRow $row): array => [
                'vat_rate_bp' => $row->vatRateBasisPoints,
                'vat_rate_label' => intdiv($row->vatRateBasisPoints, 100).'%',
                'sales_net' => $row->salesNet,
                'sales_vat' => $row->salesVat,
                'sales_gross' => $row->salesGross,
                'returns_net' => $row->returnsNet,
                'returns_vat' => $row->returnsVat,
                'returns_gross' => $row->returnsGross,
                'net' => $row->net,
                'vat' => $row->vat,
                'gross' => $row->gross,
                'sales_net_formatted' => $money($row->salesNet),
                'sales_vat_formatted' => $money($row->salesVat),
                'sales_gross_formatted' => $money($row->salesGross),
                'returns_net_formatted' => $money($row->returnsNet),
                'returns_vat_formatted' => $money($row->returnsVat),
                'returns_gross_formatted' => $money($row->returnsGross),
                'net_formatted' => $money($row->net),
                'vat_formatted' => $money($row->vat),
                'gross_formatted' => $money($row->gross),
            ], $vatBreakdown),
            'payment_breakdown' => array_map(static fn (PaymentBreakdownRow $row): array => [
                'payment_method' => $row->paymentMethod->value,
                'payment_method_label' => $row->paymentMethod->label(),
                'sales_count' => $row->salesCount,
                'sales_gross' => $row->salesGross,
                'returns_count' => $row->returnsCount,
                'returns_gross' => $row->returnsGross,
                'net_gross' => $row->netGross,
                'net_rounding' => $row->salesRounding - $row->returnsRounding,
                'sales_gross_formatted' => $money($row->salesGross),
                'returns_gross_formatted' => $money($row->returnsGross),
                'net_gross_formatted' => $money($row->netGross),
                'net_rounding_formatted' => $money($row->salesRounding - $row->returnsRounding),
                'net_settled_formatted' => $money($row->netGross + $row->salesRounding - $row->returnsRounding),
            ], $paymentBreakdown),
            'cash_summary' => [
                'session_count' => $cashSummary->sessionCount,
                'open_session_count' => $cashSummary->openSessionCount,
                'closed_session_count' => $cashSummary->closedSessionCount,
                'opening_float_total' => $cashSummary->openingFloatTotal,
                'cash_sales_total' => $cashSummary->cashSalesTotal,
                'cash_in_total' => $cashSummary->cashInTotal,
                'cash_out_total' => $cashSummary->cashOutTotal,
                'expected_cash_total' => $cashSummary->expectedCashTotal,
                'counted_cash_total' => $cashSummary->countedCashTotal,
                'difference_total' => $cashSummary->differenceTotal,
                'opening_float_total_formatted' => $money($cashSummary->openingFloatTotal),
                'cash_sales_total_formatted' => $money($cashSummary->cashSalesTotal),
                'cash_in_total_formatted' => $money($cashSummary->cashInTotal),
                'cash_out_total_formatted' => $money($cashSummary->cashOutTotal),
                'expected_cash_total_formatted' => $money($cashSummary->expectedCashTotal),
                'counted_cash_total_formatted' => $cashSummary->countedCashTotal === null ? null : $money($cashSummary->countedCashTotal),
                'difference_total_formatted' => $cashSummary->differenceTotal === null ? null : $money($cashSummary->differenceTotal),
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
                    'opening_float_formatted' => $money($session->openingFloat),
                    'expected_cash_formatted' => $money($session->expectedCash),
                    'counted_cash_formatted' => $session->countedCash === null ? null : $money($session->countedCash),
                    'difference_formatted' => $session->difference === null ? null : $money($session->difference),
                ], $cashSummary->sessions),
            ],
        ];
    }

    private function closingErrorMessage(string $reason): string
    {
        return match ($reason) {
            'already_closed' => __('pos::pos.errors.already_closed'),
            'unknown_location' => __('pos::pos.errors.unknown_location'),
            'window_overlaps_existing' => __('pos::pos.errors.window_overlaps_existing'),
            'closing_in_progress' => __('pos::pos.errors.closing_in_progress'),
            'day_not_finished' => __('pos::pos.errors.day_not_finished'),
            'amount_out_of_range' => __('pos::pos.errors.closing_amount_out_of_range'),
            default => __('pos::pos.errors.unknown_tenant'),
        };
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
