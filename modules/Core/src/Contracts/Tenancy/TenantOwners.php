<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

use App\Models\User;

interface TenantOwners
{
    /**
     * @return list<User>
     */
    public function of(int $tenantId): array;
}
