<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use App\Deploy\ContractPolicy;
use App\Deploy\ContractStatus;
use App\Deploy\SemanticVersion;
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

    public function sync(): PermissionSyncResult
    {
        $result = $this->database->transaction(function (): PermissionSyncResult {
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

                foreach (array_diff($desired, $this->grantedPermissionIds($role)) as $name => $permissionId) {
                    $this->database->table('core_role_has_permissions')->insertOrIgnore([
                        'role_id' => $role->id,
                        'permission_id' => $permissionId,
                    ]);
                    $granted[] = $systemRole->value.':'.$name;
                }
            }

            sort($granted);

            return new PermissionSyncResult($createdPermissions, $createdRoles, $granted);
        });

        if ($result->changed()) {
            $this->forgetCaches();
        }

        return $result;
    }

    public function prune(?ContractPolicy $policy): PermissionPruneResult
    {
        $retired = $this->catalog->retired();
        $declared = array_keys($this->catalog->all());

        $stored = Permission::query()
            ->where('guard_name', TenantPermissions::GUARD)
            ->orderBy('name')
            ->get();

        $pruned = [];
        $deferred = [];
        $unmarked = [];

        foreach ($stored as $permission) {
            if (! in_array($permission->name, $declared, true)) {
                $unmarked[] = $permission->name;

                continue;
            }

            $unusedSince = $retired[$permission->name] ?? null;

            if ($unusedSince === null) {
                continue;
            }

            if ($policy !== null) {
                $decision = $policy->decide($permission->name, $permission->name, SemanticVersion::parse($unusedSince));

                if ($decision->status !== ContractStatus::Due) {
                    $deferred[$permission->name] = $decision->reason;

                    continue;
                }
            }

            $this->database->transaction(static function () use ($permission): void {
                $permission->delete();
            });
            $pruned[] = $permission->name;
        }

        if ($pruned !== []) {
            $this->forgetCaches();
        }

        return new PermissionPruneResult($pruned, $deferred, $unmarked);
    }

    private function forgetCaches(): void
    {
        $this->registrar->forgetCachedPermissions();
        $this->permissions->forget();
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
