<?php

declare(strict_types=1);

use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Forward-only: down() is intentionally empty. The grants cannot be told apart from the ones a tenant
 * owner gives to a custom role later, so rolling back would take rights away that were granted by hand.
 */
return new class extends Migration
{
    private const string SOURCE = 'invoicing.invoices.manage';

    private const array GRANTED = ['invoicing.invoices.issue', 'invoicing.invoices.send'];

    public function up(): void
    {
        $sourceId = DB::table('core_permissions')
            ->where('name', self::SOURCE)
            ->where('guard_name', TenantPermissions::GUARD)
            ->value('id');

        if ($sourceId === null) {
            return;
        }

        $roleIds = DB::table('core_role_has_permissions')
            ->join('core_roles', 'core_roles.id', '=', 'core_role_has_permissions.role_id')
            ->where('core_role_has_permissions.permission_id', $sourceId)
            ->whereNotNull('core_roles.tenant_id')
            ->pluck('core_role_has_permissions.role_id')
            ->all();

        if ($roleIds === []) {
            return;
        }

        $now = now();

        foreach (self::GRANTED as $name) {
            DB::table('core_permissions')->insertOrIgnore([
                'name' => $name,
                'guard_name' => TenantPermissions::GUARD,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $permissionId = DB::table('core_permissions')
                ->where('name', $name)
                ->where('guard_name', TenantPermissions::GUARD)
                ->value('id');

            foreach ($roleIds as $roleId) {
                DB::table('core_role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(TenantPermissions::class)->forget();
    }

    public function down(): void {}
};
