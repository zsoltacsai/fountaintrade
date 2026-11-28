<?php

declare(strict_types=1);

namespace FountainTrade\Core\Features;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final class NoTenantContext implements TenantContext
{
    public function currentTenantId(): ?string
    {
        return null;
    }

    public function exists(string $tenantId): bool
    {
        return false;
    }
}
