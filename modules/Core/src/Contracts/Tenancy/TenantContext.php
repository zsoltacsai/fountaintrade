<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantContext
{
    public function currentTenantId(): ?string;

    public function exists(string $tenantId): bool;
}
