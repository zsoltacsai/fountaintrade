<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;

interface TwoFactorRequirement
{
    public function isRequiredFor(Authenticatable $user): bool;

    /**
     * @return list<SystemRole>
     */
    public function requiredRoles(): array;
}
