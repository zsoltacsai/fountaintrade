<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Lifecycle;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class NavProductionApprovalPurger implements TenantDataPurger
{
    public function module(): string
    {
        return 'invoicing-hu';
    }

    public function purge(int $tenantId): int
    {
        return DB::table('invoicinghu_nav_production_approvals')->where('tenant_id', $tenantId)->delete();
    }
}
