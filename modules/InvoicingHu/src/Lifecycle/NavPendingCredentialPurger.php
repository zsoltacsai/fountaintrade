<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Lifecycle;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class NavPendingCredentialPurger implements TenantDataPurger
{
    public function module(): string
    {
        return 'invoicing-hu';
    }

    public function purge(int $tenantId): int
    {
        return DB::table('invoicing_hu_nav_pending_credentials')->where('tenant_id', $tenantId)->delete();
    }
}
