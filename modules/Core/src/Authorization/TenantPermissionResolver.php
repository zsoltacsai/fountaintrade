<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

final class TenantPermissionResolver implements TenantPermissions
{
    /** @var array<string, array{roles: list<string>, systemRoles: list<string>, permissions: list<string>}> */
    private array $resolved = [];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PermissionCatalog $catalog,
        private readonly ConnectionInterface $database,
    ) {}

    public function allows(Authenticatable $user, string $permission): bool
    {
        if (! $this->catalog->has($permission)) {
            return false;
        }

        return in_array($permission, $this->permissionsFor($user), true);
    }

    public function permissionsFor(Authenticatable $user): array
    {
        return $this->resolve($user)['permissions'];
    }

    public function rolesFor(Authenticatable $user): array
    {
        return $this->resolve($user)['roles'];
    }

    public function hasRole(Authenticatable $user, SystemRole $role): bool
    {
        return in_array($role->value, $this->resolve($user)['systemRoles'], true);
    }

    public function defined(string $permission): bool
    {
        return $this->catalog->has($permission);
    }

    public function forget(): void
    {
        $this->resolved = [];
    }

    /**
     * @return list<int>
     */
    public function tenantsWhereUserHas(Authenticatable $user, SystemRole $role): array
    {
        $identity = self::identity($user);

        if ($identity === null) {
            return [];
        }

        /** @var list<int> $tenantIds */
        $tenantIds = $this->assignments($identity[0], $identity[1])
            ->whereNull('core_roles.tenant_id')
            ->where('core_roles.name', $role->value)
            ->orderBy('core_model_has_roles.tenant_id')
            ->distinct()
            ->pluck('core_model_has_roles.tenant_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return $tenantIds;
    }

    /**
     * @return array{roles: list<string>, systemRoles: list<string>, permissions: list<string>}
     */
    private function resolve(Authenticatable $user): array
    {
        $empty = ['roles' => [], 'systemRoles' => [], 'permissions' => []];
        $tenantId = $this->tenantContext->currentTenantId();
        $identity = self::identity($user);

        if ($tenantId === null || $identity === null || ! ctype_digit($tenantId)) {
            return $empty;
        }

        $key = $tenantId.'|'.$identity[0].'|'.$identity[1];

        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        $rows = $this->assignments($identity[0], $identity[1])
            ->where('core_model_has_roles.tenant_id', (int) $tenantId)
            ->where(static fn (Builder $query): Builder => $query
                ->whereNull('core_roles.tenant_id')
                ->orWhere('core_roles.tenant_id', (int) $tenantId))
            ->leftJoin('core_role_has_permissions', 'core_role_has_permissions.role_id', '=', 'core_roles.id')
            ->leftJoin('core_permissions', static fn (JoinClause $join): JoinClause => $join
                ->on('core_permissions.id', '=', 'core_role_has_permissions.permission_id')
                ->where('core_permissions.guard_name', '=', TenantPermissions::GUARD))
            ->get(['core_roles.name as role', 'core_roles.tenant_id as role_tenant_id', 'core_permissions.name as permission']);

        $roles = [];
        $systemRoles = [];
        $permissions = [];

        foreach ($rows as $row) {
            $role = (string) $row->role;
            $roles[$role] = true;

            if ($row->role_tenant_id === null) {
                $systemRoles[$role] = true;
            }

            if (is_string($row->permission) && $this->catalog->has($row->permission)) {
                $permissions[$row->permission] = true;
            }
        }

        $roleNames = array_keys($roles);
        $permissionNames = array_keys($permissions);
        sort($roleNames);
        sort($permissionNames);

        return $this->resolved[$key] = [
            'roles' => array_map('strval', $roleNames),
            'systemRoles' => array_map('strval', array_keys($systemRoles)),
            'permissions' => array_map('strval', $permissionNames),
        ];
    }

    private function assignments(string $morphClass, int $userId): Builder
    {
        return $this->database->table('core_model_has_roles')
            ->join('core_roles', 'core_roles.id', '=', 'core_model_has_roles.role_id')
            ->join('core_tenant_user', static fn (JoinClause $join): JoinClause => $join
                ->on('core_tenant_user.user_id', '=', 'core_model_has_roles.model_id')
                ->on('core_tenant_user.tenant_id', '=', 'core_model_has_roles.tenant_id'))
            ->join('tenants', static fn (JoinClause $join): JoinClause => $join
                ->on('tenants.id', '=', 'core_model_has_roles.tenant_id')
                ->whereNull('tenants.deleted_at'))
            ->where('core_model_has_roles.model_type', $morphClass)
            ->where('core_model_has_roles.model_id', $userId)
            ->where('core_tenant_user.status', TenantMembershipStatus::Active->value)
            ->where('core_roles.guard_name', TenantPermissions::GUARD);
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private static function identity(Authenticatable $user): ?array
    {
        if (! $user instanceof Model) {
            return null;
        }

        $key = $user->getKey();

        if (! is_int($key) && ! (is_string($key) && ctype_digit($key))) {
            return null;
        }

        return [$user->getMorphClass(), (int) $key];
    }
}
