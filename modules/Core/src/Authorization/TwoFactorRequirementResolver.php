<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Authorization\TwoFactorRequirement;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;

final readonly class TwoFactorRequirementResolver implements TwoFactorRequirement
{
    public function __construct(
        private TenantContext $tenantContext,
        private TenantPermissions $permissions,
    ) {}

    public function isRequiredFor(Authenticatable $user): bool
    {
        if ($this->tenantContext->currentTenantId() === null) {
            return false;
        }

        foreach ($this->requiredRoles() as $role) {
            if ($this->permissions->hasRole($user, $role)) {
                return true;
            }
        }

        return false;
    }

    public function requiredRoles(): array
    {
        $configured = config('two-factor.required_roles', []);
        $roles = [SystemRole::Owner];

        foreach (is_array($configured) ? $configured : [] as $name) {
            $role = is_string($name) ? SystemRole::tryFrom(mb_strtolower(trim($name))) : null;

            if ($role instanceof SystemRole && ! in_array($role, $roles, true)) {
                $roles[] = $role;
            }
        }

        return $roles;
    }
}
