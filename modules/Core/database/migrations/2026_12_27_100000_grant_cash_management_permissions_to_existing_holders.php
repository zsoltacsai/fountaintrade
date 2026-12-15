<?php

declare(strict_types=1);

use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Forward-only: down() is intentionally empty. The old cash.* rows stay in place for the rollback
 * window, and the copied grants cannot be told apart from the ones given by hand later.
 */
return new class extends Migration
{
    private const array RENAMED = [
        'cash.view' => 'cash-management.view',
        'cash.manage' => 'cash-management.manage',
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::RENAMED as $old => $new) {
            $oldId = $this->permissionId($old);

            if ($oldId === null) {
                continue;
            }

            DB::table('core_permissions')->insertOrIgnore([
                'name' => $new,
                'guard_name' => TenantPermissions::GUARD,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $newId = $this->permissionId($new);

            if ($newId === null) {
                continue;
            }

            foreach (DB::table('core_role_has_permissions')->where('permission_id', $oldId)->pluck('role_id') as $roleId) {
                DB::table('core_role_has_permissions')->insertOrIgnore([
                    'permission_id' => $newId,
                    'role_id' => $roleId,
                ]);
            }

            foreach (DB::table('core_model_has_permissions')->where('permission_id', $oldId)->get() as $grant) {
                DB::table('core_model_has_permissions')->insertOrIgnore([
                    'permission_id' => $newId,
                    'model_type' => $grant->model_type,
                    'model_id' => $grant->model_id,
                    'tenant_id' => $grant->tenant_id,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(TenantPermissions::class)->forget();
    }

    public function down(): void {}

    private function permissionId(string $name): int|string|null
    {
        return DB::table('core_permissions')
            ->where('name', $name)
            ->where('guard_name', TenantPermissions::GUARD)
            ->value('id');
    }
};
