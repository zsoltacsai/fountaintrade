<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;

interface TenantPermissions
{
    public const string GUARD = 'web';

    public function allows(Authenticatable $user, string $permission): bool;

    /**
     * @return list<string>
     */
    public function permissionsFor(Authenticatable $user): array;

    /**
     * @return list<string>
     */
    public function rolesFor(Authenticatable $user): array;

    public function hasRole(Authenticatable $user, SystemRole $role): bool;

    public function defined(string $permission): bool;

    public function forget(): void;
}
