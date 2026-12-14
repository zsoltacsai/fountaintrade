<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Lifecycle;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class OwnInvoicingDataPurger implements TenantDataPurger
{
    public function module(): string
    {
        return 'invoicing-own';
    }

    public function purge(int $tenantId): int
    {
        return DB::table('invoicing_own_settings')->where('tenant_id', $tenantId)->delete();
    }
}
