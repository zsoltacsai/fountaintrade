<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantDataPurge
{
    /**
     * @return array<string, int>
     */
    public function purge(int $tenantId): array;
}
