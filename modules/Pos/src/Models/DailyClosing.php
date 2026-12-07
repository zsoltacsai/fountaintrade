<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Pos\Closings\ClosingWindow;
use FountainTrade\Pos\Contracts\ClosingCashSessionSummary;
use FountainTrade\Pos\Contracts\ClosingCashSummary;
use FountainTrade\Pos\Contracts\DailyClosingData;
use FountainTrade\Pos\Contracts\ManualLineSummary;
use FountainTrade\Pos\Contracts\PaymentBreakdownRow;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\VatBreakdownRow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property Carbon $closing_date
 * @property int|null $location_id
 * @property string $scope_key
 * @property string $currency_code
 * @property int $sales_count
 * @property int $returns_count
 * @property int $sales_net_total
 * @property int $sales_vat_total
 * @property int $sales_gross_total
 * @property int $returns_net_total
 * @property int $returns_vat_total
 * @property int $returns_gross_total
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property array<int, array<string, mixed>> $vat_breakdown
 * @property array<int, array<string, mixed>> $payment_breakdown
 * @property array<string, mixed> $cash_summary
 * @property array<string, mixed>|null $manual_summary
 * @property string|null $note
 * @property int|null $actor_id
 * @property Carbon $closed_at
 * @property string|null $timezone
 * @property Carbon|null $window_starts_at
 * @property Carbon|null $window_ends_at
 */
#[Fillable([
    'closing_date',
    'location_id',
    'scope_key',
    'currency_code',
    'sales_count',
    'returns_count',
    'sales_net_total',
    'sales_vat_total',
    'sales_gross_total',
    'returns_net_total',
    'returns_vat_total',
    'returns_gross_total',
    'net_total',
    'vat_total',
    'gross_total',
    'vat_breakdown',
    'payment_breakdown',
    'cash_summary',
    'manual_summary',
    'note',
    'actor_id',
    'closed_at',
    'timezone',
    'window_starts_at',
    'window_ends_at',
])]
final class DailyClosing extends Model
{
    use BelongsToTenant;

    protected $table = 'pos_daily_closings';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'closing_date' => 'immutable_date',
            'sales_count' => 'integer',
            'returns_count' => 'integer',
            'sales_net_total' => 'integer',
            'sales_vat_total' => 'integer',
            'sales_gross_total' => 'integer',
            'returns_net_total' => 'integer',
            'returns_vat_total' => 'integer',
            'returns_gross_total' => 'integer',
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
            'vat_breakdown' => 'array',
            'payment_breakdown' => 'array',
            'cash_summary' => 'array',
            'manual_summary' => 'array',
            'closed_at' => 'immutable_datetime',
            'window_starts_at' => 'immutable_datetime',
            'window_ends_at' => 'immutable_datetime',
        ];
    }

    public function isLegacyBoundary(): bool
    {
        return $this->timezone === null || $this->window_starts_at === null || $this->window_ends_at === null;
    }

    public function window(): ClosingWindow
    {
        if ($this->timezone === null || $this->window_starts_at === null || $this->window_ends_at === null) {
            return ClosingWindow::legacyDay($this->closing_date->toDateString());
        }

        return new ClosingWindow($this->timezone, $this->window_starts_at->toImmutable(), $this->window_ends_at->toImmutable());
    }

    public function toData(): DailyClosingData
    {
        $window = $this->window();

        $vatRows = array_map(
            static fn (array $row): VatBreakdownRow => new VatBreakdownRow(
                vatRateBasisPoints: (int) ($row['vat_rate_bp'] ?? 0),
                salesNet: (int) ($row['sales_net'] ?? 0),
                salesVat: (int) ($row['sales_vat'] ?? 0),
                salesGross: (int) ($row['sales_gross'] ?? 0),
                returnsNet: (int) ($row['returns_net'] ?? 0),
                returnsVat: (int) ($row['returns_vat'] ?? 0),
                returnsGross: (int) ($row['returns_gross'] ?? 0),
                net: (int) ($row['net'] ?? 0),
                vat: (int) ($row['vat'] ?? 0),
                gross: (int) ($row['gross'] ?? 0),
            ),
            array_values($this->vat_breakdown),
        );

        $paymentRows = array_map(
            static fn (array $row): PaymentBreakdownRow => new PaymentBreakdownRow(
                paymentMethod: PaymentMethod::from((string) ($row['payment_method'] ?? PaymentMethod::Cash->value)),
                salesCount: (int) ($row['sales_count'] ?? 0),
                salesGross: (int) ($row['sales_gross'] ?? 0),
                returnsCount: (int) ($row['returns_count'] ?? 0),
                returnsGross: (int) ($row['returns_gross'] ?? 0),
                netGross: (int) ($row['net_gross'] ?? 0),
                salesRounding: (int) ($row['sales_rounding'] ?? 0),
                returnsRounding: (int) ($row['returns_rounding'] ?? 0),
            ),
            array_values($this->payment_breakdown),
        );

        $manual = $this->manual_summary ?? [];
        $cash = $this->cash_summary;
        $rawSessions = is_array($cash['sessions'] ?? null) ? $cash['sessions'] : [];
        $cashSessions = array_map(
            static fn (array $session): ClosingCashSessionSummary => new ClosingCashSessionSummary(
                sessionId: (int) ($session['session_id'] ?? 0),
                registerId: (int) ($session['register_id'] ?? 0),
                registerName: (string) ($session['register_name'] ?? ''),
                locationId: (int) ($session['location_id'] ?? 0),
                status: (string) ($session['status'] ?? ''),
                openingFloat: (int) ($session['opening_float'] ?? 0),
                expectedCash: (int) ($session['expected_cash'] ?? 0),
                countedCash: isset($session['counted_cash']) ? (int) $session['counted_cash'] : null,
                difference: isset($session['difference']) ? (int) $session['difference'] : null,
            ),
            array_values(array_filter($rawSessions, 'is_array')),
        );

        return new DailyClosingData(
            id: $this->id,
            tenantId: $this->tenant_id,
            closingDate: $this->closing_date->toImmutable(),
            locationId: $this->location_id,
            currencyCode: $this->currency_code,
            salesCount: $this->sales_count,
            returnsCount: $this->returns_count,
            salesNetTotal: $this->sales_net_total,
            salesVatTotal: $this->sales_vat_total,
            salesGrossTotal: $this->sales_gross_total,
            returnsNetTotal: $this->returns_net_total,
            returnsVatTotal: $this->returns_vat_total,
            returnsGrossTotal: $this->returns_gross_total,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            vatBreakdown: $vatRows,
            paymentBreakdown: $paymentRows,
            cashSummary: new ClosingCashSummary(
                sessionCount: (int) ($cash['session_count'] ?? 0),
                openSessionCount: (int) ($cash['open_session_count'] ?? 0),
                closedSessionCount: (int) ($cash['closed_session_count'] ?? 0),
                openingFloatTotal: (int) ($cash['opening_float_total'] ?? 0),
                cashSalesTotal: (int) ($cash['cash_sales_total'] ?? 0),
                cashInTotal: (int) ($cash['cash_in_total'] ?? 0),
                cashOutTotal: (int) ($cash['cash_out_total'] ?? 0),
                expectedCashTotal: (int) ($cash['expected_cash_total'] ?? 0),
                countedCashTotal: isset($cash['counted_cash_total']) ? (int) $cash['counted_cash_total'] : null,
                differenceTotal: isset($cash['difference_total']) ? (int) $cash['difference_total'] : null,
                sessions: $cashSessions,
            ),
            note: $this->note,
            actorId: $this->actor_id,
            closedAt: $this->closed_at->toImmutable(),
            timezone: $window->timezone,
            windowStartsAt: $window->startsAt,
            windowEndsAt: $window->endsAt,
            legacyBoundary: $this->isLegacyBoundary(),
            manualLines: new ManualLineSummary(
                salesLineCount: (int) ($manual['sales_line_count'] ?? 0),
                salesGross: (int) ($manual['sales_gross'] ?? 0),
                returnsLineCount: (int) ($manual['returns_line_count'] ?? 0),
                returnsGross: (int) ($manual['returns_gross'] ?? 0),
            ),
        );
    }
}
