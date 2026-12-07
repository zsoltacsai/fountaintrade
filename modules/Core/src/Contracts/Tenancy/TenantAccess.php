<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantAccess
{
    public const string ENFORCEMENT_FLAG = 'billing.enforcement';

    public function mode(int $tenantId): TenantAccessMode;

    public function set(int $tenantId, TenantAccessMode $mode, string $source, ?int $actorId = null): bool;
}
