<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Models\Permission;
use FountainTrade\Core\Models\Role;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

final readonly class PermissionSynchronizer
{
    public function __construct(
        private PermissionCatalog $catalog,
        private PermissionRegistrar $registrar,
        private ConnectionInterface $database,
        private TenantPermissions $permissions,
    ) {}

    public function sync(bool $prune = false): PermissionSyncResult
    {
        $result = $this->database->transaction(function () use ($prune): PermissionSyncResult {
            $createdPermissions = [];
            $permissionIds = [];

            foreach ($this->catalog->names() as $name) {
                $permission = Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => TenantPermissions::GUARD]);
                $permissionIds[$name] = $permission->id;

                if ($permission->wasRecentlyCreated) {
                    $createdPermissions[] = $name;
                }
            }

            $createdRoles = [];
            $granted = [];
            $revoked = [];

            foreach (SystemRole::cases() as $systemRole) {
                $role = Role::query()->firstOrCreate([
                    'tenant_id' => null,
                    'name' => $systemRole->value,
                    'guard_name' => TenantPermissions::GUARD,
                ]);

                if ($role->wasRecentlyCreated) {
                    $createdRoles[] = $systemRole->value;
                }

                $desired = array_intersect_key($permissionIds, array_flip($this->catalog->grantsFor($systemRole)));
                $current = $this->grantedPermissionIds($role);

                foreach (array_diff($desired, $current) as $name => $permissionId) {
                    $this->database->table('core_role_has_permissions')->insertOrIgnore([
                        'role_id' => $role->id,
                        'permission_id' => $permissionId,
                    ]);
                    $granted[] = $systemRole->value.':'.$name;
                }

                if ($prune) {
                    $obsolete = array_diff($current, $desired);

                    if ($obsolete !== []) {
                        $this->database->table('core_role_has_permissions')
                            ->where('role_id', $role->id)
                            ->whereIn('permission_id', array_values($obsolete))
                            ->delete();

                        foreach (array_keys($obsolete) as $name) {
                            $revoked[] = $systemRole->value.':'.$name;
                        }
                    }
                }
            }

            $prunedPermissions = [];

            if ($prune) {
                $undeclared = Permission::query()
                    ->where('guard_name', TenantPermissions::GUARD)
                    ->whereNotIn('name', $this->catalog->names())
                    ->get();

                foreach ($undeclared as $permission) {
                    $prunedPermissions[] = $permission->name;
                    $permission->delete();
                }
            }

            sort($granted);
            sort($revoked);

            return new PermissionSyncResult($createdPermissions, $createdRoles, $granted, $revoked, $prunedPermissions);
        });

        if ($result->changed()) {
            $this->registrar->forgetCachedPermissions();
            $this->permissions->forget();
        }

        return $result;
    }

    /**
     * @return array<string, int>
     */
    private function grantedPermissionIds(Role $role): array
    {
        /** @var array<string, int> $ids */
        $ids = $this->database->table('core_role_has_permissions')
            ->join('core_permissions', 'core_permissions.id', '=', 'core_role_has_permissions.permission_id')
            ->where('core_role_has_permissions.role_id', $role->id)
            ->pluck('core_permissions.id', 'core_permissions.name')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }
}
