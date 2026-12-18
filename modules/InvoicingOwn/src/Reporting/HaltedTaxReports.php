<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use Illuminate\Support\Facades\DB;

final class HaltedTaxReports
{
    /**
     * @return list<int>
     */
    public function release(int $tenantId, ?int $reportId = null): array
    {
        return DB::transaction(function () use ($tenantId, $reportId): array {
            $query = OwnTaxReport::query()->where('tenant_id', $tenantId)->where('status', TaxReportingState::Halted)->orderBy('id')->lockForUpdate();

            if ($reportId !== null) {
                $query->whereKey($reportId);
            }

            $released = [];

            foreach ($query->get() as $report) {
                $resume = $report->resume_status ?? TaxReportingState::AwaitingResult;
                $report->forceFill([
                    'status' => $resume,
                    'resume_status' => null,
                    'attempts' => $resume === TaxReportingState::Pending ? 0 : $report->attempts,
                    'checks' => 0,
                    'next_attempt_at' => now(),
                ])->save();
                $released[] = $report->id;
            }

            return $released;
        });
    }
}
