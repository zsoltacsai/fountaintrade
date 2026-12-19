<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Invoicing\Contracts\Country\OpenTaxReports;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use Illuminate\Support\Facades\DB;

final readonly class EloquentOpenTaxReports implements OpenTaxReports
{
    public function countForTenant(int $tenantId): int
    {
        return DB::table('invoicing_own_tax_reports')
            ->where('tenant_id', $tenantId)
            ->whereNotIn('status', [TaxReportingState::Accepted->value, TaxReportingState::AcceptedWithWarnings->value])
            ->count();
    }
}
