<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final readonly class DueTaxReports
{
    /**
     * @return list<array{id: int, tenant_id: int}>
     */
    public function find(int $limit, ?int $tenantId = null): array
    {
        $now = now();
        $stale = $now->copy()->subSeconds(TaxReportSchedule::STALE_SUBMISSION_SECONDS);

        $rows = DB::table('invoicing_own_tax_reports as r')
            ->leftJoin('invoicing_own_tax_reports as p', static function (JoinClause $join): void {
                $join->on('p.id', '=', 'r.depends_on_report_id')->on('p.tenant_id', '=', 'r.tenant_id');
            })
            ->where(function (Builder $query) use ($now, $stale): void {
                $query->where(function (Builder $open) use ($now): void {
                    $open->whereIn('r.status', [
                        TaxReportingState::Pending->value,
                        TaxReportingState::RetryLater->value,
                        TaxReportingState::AwaitingResult->value,
                        TaxReportingState::Unknown->value,
                    ])->where(function (Builder $due) use ($now): void {
                        $due->whereNull('r.next_attempt_at')->orWhere('r.next_attempt_at', '<=', $now);
                    });
                })->orWhere(function (Builder $abandoned) use ($stale): void {
                    $abandoned->where('r.status', TaxReportingState::Submitting->value)->where('r.last_attempt_at', '<=', $stale);
                });
            })
            ->where(function (Builder $dependency): void {
                $dependency->whereNull('r.depends_on_report_id')->orWhereIn('p.status', [
                    TaxReportingState::Accepted->value,
                    TaxReportingState::AcceptedWithWarnings->value,
                ]);
            })
            ->whereNotExists(function (Builder $halted): void {
                $halted->selectRaw('1')
                    ->from('invoicing_own_tax_reports as h')
                    ->whereColumn('h.tenant_id', 'r.tenant_id')
                    ->whereColumn('h.country_code', 'r.country_code')
                    ->where('h.status', TaxReportingState::Halted->value);
            })
            ->when($tenantId !== null, static fn (Builder $query) => $query->where('r.tenant_id', $tenantId))
            ->orderBy('r.id')
            ->limit($limit)
            ->get(['r.id', 'r.tenant_id']);

        return array_values($rows->map(static fn (object $row): array => ['id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_id])->all());
    }
}
