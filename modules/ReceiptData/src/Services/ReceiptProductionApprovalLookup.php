<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final readonly class ReceiptProductionApprovalLookup
{
    public function __construct(private TenantContext $tenants) {}

    public function isApproved(int $tenantId): bool
    {
        return DB::table('receipt_data_production_approvals')
            ->where('tenant_id', $tenantId)
            ->whereNull('revoked_at')
            ->exists();
    }

    public function approvedForCurrentTenant(): bool
    {
        $tenantId = $this->tenants->currentTenantId();

        return $tenantId !== null && $tenantId !== '' && $this->isApproved((int) $tenantId);
    }
}
