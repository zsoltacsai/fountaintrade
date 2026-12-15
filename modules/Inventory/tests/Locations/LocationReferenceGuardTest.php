<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Locations;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Contracts\TableLocationReferenceGuard;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Services\LocationReferences;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class LocationReferenceGuardTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_location_used_by_a_cash_register_cannot_be_deleted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        $this->actAsTenant($tenantId);
        DB::table('cash_registers')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $location->id,
            'name' => 'Main till',
            'currency_code' => 'HUF',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))->assertStatus(409);

        $this->assertNotNull(Location::query()->find($location->id));
        $this->assertSame(1, DB::table('cash_registers')->where('location_id', $location->id)->count());
    }

    public function test_an_unreferenced_location_is_still_deletable(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))->assertOk();

        $this->assertNull(Location::query()->find($location->id));
    }

    public function test_an_active_location_cannot_be_deleted_even_when_nothing_references_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))
            ->assertStatus(409)
            ->assertJsonPath('message', __('inventory::inventory.locations.errors.must_be_inactive'));

        $this->assertNotNull(Location::query()->find($location->id));
    }

    public function test_a_reference_created_between_the_check_and_the_delete_is_not_prevented_by_the_guard(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        $this->actAsTenant($tenantId);

        Event::listen('eloquent.deleting: '.Location::class, static function (Location $deleting) use ($tenantId): void {
            DB::table('cash_registers')->insert([
                'tenant_id' => $tenantId,
                'location_id' => $deleting->id,
                'name' => 'Raced till',
                'currency_code' => 'HUF',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($manager)->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))->assertOk();

        $this->assertNull(Location::query()->find($location->id));
        $this->assertSame(1, DB::table('cash_registers')->where('location_id', $location->id)->count());
    }

    public function test_the_table_guard_looks_only_at_the_current_tenant(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $otherLocation = $this->createLocation($otherTenant);
        DB::table('cash_registers')->insert([
            'tenant_id' => $otherTenant,
            'location_id' => $otherLocation->id,
            'name' => 'Foreign till',
            'currency_code' => 'HUF',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsTenant($tenantId);
        $guard = new TableLocationReferenceGuard($this->app->make(TenantContext::class), ['cash_registers.location_id']);

        $this->assertFalse($guard->isReferenced($location->id));
        $this->assertFalse($guard->isReferenced($otherLocation->id));
    }

    public function test_every_location_column_outside_the_inventory_module_is_declared_by_a_guard(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The schema scan needs information_schema on MariaDB.');
        }

        $columns = DB::select(
            "select table_name as table_name, column_name as column_name from information_schema.columns where table_schema = database() and (column_name = 'location_id' or column_name like '%\\_location\\_id') and table_name not like 'inventory\\_%'",
        );
        $found = array_map(static function (object $row): string {
            $values = (array) $row;

            return $values['table_name'].'.'.$values['column_name'];
        }, $columns);
        $declared = $this->app->make(LocationReferences::class)->declared();
        sort($found);
        sort($declared);

        $this->assertNotSame([], $found);
        $this->assertSame([], array_values(array_diff($found, $declared)), 'A table references inventory locations without a LocationReferenceGuard declaring it.');
        $this->assertSame([], array_values(array_diff($declared, $found)), 'A LocationReferenceGuard declares a column that does not exist.');
    }
}
