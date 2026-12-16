<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Locations;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class LocationManagementTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_manager_sees_only_the_locations_of_the_current_tenant(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($tenantA, ['code' => 'A-1', 'name' => 'Shop A']);
        $this->createLocation($tenantB, ['code' => 'B-1', 'name' => 'Shop B']);
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->get(route('inventory.locations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/Locations')
                ->has('locations', 1)
                ->where('locations.0.code', 'A-1')
                ->where('locations.0.name', 'Shop A')
                ->where('canManage', true));
    }

    public function test_a_manager_creates_and_updates_a_location(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('inventory.locations.store'), [
                'code' => '  BUD-01  ',
                'name' => '  Main street shop  ',
                'address_line1' => 'Main street 1.',
                'city' => 'Budapest',
                'postal_code' => '1011',
                'active' => true,
            ])
            ->assertRedirect(route('inventory.locations.index'))
            ->assertSessionHasNoErrors();

        $location = Location::query()->where('code', 'BUD-01')->firstOrFail();

        $this->assertSame($tenantId, $location->tenant_id);
        $this->assertSame('Main street shop', $location->name);
        $this->assertSame('Main street 1.', $location->address_line1);

        $this->actingAs($manager)
            ->put(route('inventory.locations.update', ['location' => $location->id]), [
                'code' => 'BUD-01',
                'name' => 'Renamed shop',
                'active' => false,
            ])
            ->assertRedirect(route('inventory.locations.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed shop', $location->refresh()->name);
        $this->assertFalse($location->active);
    }

    public function test_a_location_code_must_be_unique_within_the_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($tenantId, ['code' => 'BUD-01']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('inventory.locations.store'), [
                'code' => 'BUD-01',
                'name' => 'Second shop',
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Location::query()->count());
    }

    public function test_the_same_location_code_can_exist_in_two_tenants(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);

        $this->createLocation($tenantA, ['code' => 'BUD-01']);
        $this->createLocation($tenantB, ['code' => 'BUD-01']);

        $this->assertSame(2, Location::withoutTenantScope()->where('code', 'BUD-01')->count());
    }

    public function test_a_location_without_movements_can_be_deleted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))
            ->assertOk()
            ->assertJson(['deleted' => true]);

        $this->assertNull(Location::query()->find($location->id));
    }

    public function test_a_location_with_movements_cannot_be_deleted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        [$productId] = $this->createProduct($tenantId);
        $this->createStockLevel($tenantId, $location->id, $productId, '0.000');
        DB::table('inventory_stock_movements')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $location->id,
            'product_id' => $productId,
            'quantity' => '1.000',
            'reason' => 'receipt',
            'note' => null,
            'actor_id' => $manager->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))
            ->assertStatus(409);

        $this->assertNotNull(Location::query()->find($location->id));
        $this->assertDatabaseMissing('core_audit_logs', [
            'action' => 'inventory.location.deleted',
            'subject_id' => $location->id,
        ]);
    }

    public function test_a_location_with_stock_rows_but_no_movements_is_refused_by_the_database_guard(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        [$productId] = $this->createProduct($tenantId);
        $this->createStockLevel($tenantId, $location->id, $productId, '0.000');
        $this->actAsTenant($tenantId);

        $this->assertDatabaseMissing('inventory_stock_movements', ['location_id' => $location->id]);

        $this->actingAs($manager)
            ->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))
            ->assertStatus(409)
            ->assertJsonPath('message', __('inventory::inventory.locations.errors.has_stock_data'));

        $this->assertNotNull(Location::query()->find($location->id));
    }

    public function test_a_racing_duplicate_location_code_is_a_validation_error_on_create(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        Event::listen('eloquent.creating: '.Location::class, static function (Location $location): void {
            $tenantId = (int) app(TenantContext::class)->currentTenantId();

            DB::table('inventory_locations')->insert([
                'tenant_id' => $tenantId,
                'code' => $location->code,
                'name' => 'Race winner',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($manager)
            ->postJson(route('inventory.locations.store'), ['code' => 'RACE-1', 'name' => 'Loser'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertDatabaseMissing('inventory_locations', ['name' => 'Loser']);
    }

    public function test_a_racing_duplicate_location_code_is_a_validation_error_on_update(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['code' => 'OLD-1', 'name' => 'Original']);
        $this->actAsTenant($tenantId);

        Event::listen('eloquent.updating: '.Location::class, static function (Location $model): void {
            DB::table('inventory_locations')->insert([
                'tenant_id' => $model->tenant_id,
                'code' => $model->code,
                'name' => 'Race winner',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($manager)
            ->putJson(route('inventory.locations.update', ['location' => $location->id]), [
                'code' => 'NEW-1',
                'name' => 'Renamed',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertDatabaseHas('inventory_locations', ['id' => $location->id, 'code' => 'OLD-1', 'name' => 'Original']);
    }

    public function test_a_cashier_cannot_manage_locations(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $location = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)
            ->getJson(route('inventory.locations.index'))
            ->assertForbidden();

        $this->actingAs($cashier)
            ->postJson(route('inventory.locations.store'), ['code' => 'X-1', 'name' => 'Shop'])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->deleteJson(route('inventory.locations.destroy', ['location' => $location->id]))
            ->assertForbidden();
    }

    public function test_a_business_workspace_cannot_create_a_second_active_location_and_a_planless_one_cannot_create_any(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'business');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('inventory.locations.store'), ['code' => 'ONE', 'name' => 'One', 'active' => true])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('inventory.locations.store'), ['code' => 'TWO', 'name' => 'Two', 'active' => true])->assertSessionHasErrors('code');

        $this->assertSame(1, Location::query()->count());

        [$planlessId, $planlessManager] = $this->tenantWithMember(SystemRole::Manager, withPlan: false);
        $this->actAsTenant($planlessId);
        $this->actingAs($planlessManager)->post(route('inventory.locations.store'), ['code' => 'A', 'name' => 'A', 'active' => true])->assertSessionHasErrors('code');

        $this->actingAs($planlessManager)->post(route('inventory.locations.store'), ['code' => 'B', 'name' => 'B', 'active' => false])->assertSessionHasErrors('code');

        $this->assertSame(0, DB::table('inventory_locations')->where('tenant_id', $planlessId)->count());
    }

    public function test_reactivating_an_inactive_location_respects_the_location_limit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'business');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('inventory.locations.store'), ['code' => 'ONE', 'name' => 'One', 'active' => true])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('inventory.locations.store'), ['code' => 'OLD', 'name' => 'Old', 'active' => false])->assertSessionHasNoErrors();

        $inactive = Location::query()->where('code', 'OLD')->firstOrFail();

        $this->actingAs($manager)
            ->putJson(route('inventory.locations.update', ['location' => $inactive->id]), ['code' => 'OLD', 'name' => 'Old', 'active' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('active');

        $this->assertFalse($inactive->refresh()->active);

        $this->actingAs($manager)
            ->putJson(route('inventory.locations.update', ['location' => $inactive->id]), ['code' => 'OLD', 'name' => 'Renamed', 'active' => false])
            ->assertOk();
    }
}
