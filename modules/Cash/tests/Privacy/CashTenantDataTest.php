<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Privacy;

use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Cash\Privacy\CashTenantData;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CashTenantDataTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    public function test_the_tenant_purge_clears_the_cash_tables_so_the_tenant_row_can_be_deleted(): void
    {
        $tenantId = $this->tenantWithCashData();
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        DB::table('cash_registers')->insert([
            'tenant_id' => $otherTenantId,
            'location_id' => $this->createLocation($otherTenantId),
            'name' => 'Other',
            'currency_code' => 'HUF',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $removed = $this->app->make(TenantDataPurge::class)->purge($tenantId);

        $this->assertGreaterThan(0, $removed['cash-management']);
        $this->assertSame(0, DB::table('cash_movements')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('cash_sessions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('cash_registers')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('cash_registers')->where('tenant_id', $otherTenantId)->count());

        DB::table('tenants')->where('id', $tenantId)->delete();

        $this->assertDatabaseMissing('tenants', ['id' => $tenantId]);
    }

    public function test_the_export_lists_the_notes_and_operator_references_and_the_eraser_clears_them(): void
    {
        $tenantId = $this->tenantWithCashData();
        $source = $this->app->make(CashTenantData::class);

        $export = $source->collectForTenant($tenantId);

        $this->assertSame('cash', $export->source);
        $this->assertContains('Float top-up', array_column($export->records, 'note'));
        $this->assertNotEmpty(array_filter(array_column($export->records, 'opened_by')));

        $outcome = $source->eraseTenant($tenantId);

        $this->assertGreaterThan(0, $outcome->anonymized);
        $this->assertSame([], $source->collectForTenant($tenantId)->records);
        $this->assertSame(1, DB::table('cash_movements')->where('tenant_id', $tenantId)->count());
        $this->assertNull(DB::table('cash_movements')->where('tenant_id', $tenantId)->value('note'));
    }

    public function test_the_permission_rename_migration_copies_the_old_grants_once(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Owner);
        $roleId = (int) DB::table('core_roles')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Till clerk',
            'guard_name' => TenantPermissions::GUARD,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $oldId = (int) DB::table('core_permissions')->insertGetId([
            'name' => 'cash.manage',
            'guard_name' => TenantPermissions::GUARD,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('core_role_has_permissions')->insert(['permission_id' => $oldId, 'role_id' => $roleId]);

        $migration = require database_path('../modules/Core/database/migrations/2026_12_27_100000_grant_cash_management_permissions_to_existing_holders.php');
        $migration->up();
        $migration->up();

        $granted = DB::table('core_role_has_permissions')
            ->join('core_permissions', 'core_permissions.id', '=', 'core_role_has_permissions.permission_id')
            ->where('core_role_has_permissions.role_id', $roleId)
            ->orderBy('core_permissions.name')
            ->pluck('core_permissions.name')
            ->all();

        $this->assertSame(['cash-management.manage', 'cash.manage'], $granted);
    }

    private function tenantWithCashData(): int
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $cash = $this->app->make(CashBook::class);
        $register = $cash->createRegister($locationId, 'Main', 'HUF', $manager->id);
        $session = $cash->open($register->id, '1000', $manager->id);
        $cash->recordMovement($session->id, CashMovementType::In, '500', 'Float top-up', $manager->id);

        return $tenantId;
    }
}
