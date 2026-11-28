<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantAware
{
    public function tenantId(): int|string|null;
}
