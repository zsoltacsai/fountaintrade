<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Locations;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LocationTenantIsolationTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_manager_cannot_update_the_location_of_another_tenant(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB, ['code' => 'B-1', 'name' => 'Foreign shop']);
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->putJson(route('inventory.locations.update', ['location' => $locationB->id]), [
                'code' => 'B-1',
                'name' => 'Hijacked',
            ])
            ->assertNotFound();

        $this->assertSame('Foreign shop', $locationB->refresh()->name);
    }

    public function test_a_manager_cannot_delete_the_location_of_another_tenant(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB, ['code' => 'B-2']);
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->deleteJson(route('inventory.locations.destroy', ['location' => $locationB->id]))
            ->assertNotFound();

        $this->assertNotNull(Location::withoutTenantScope()->find($locationB->id));
    }

    public function test_the_json_list_contains_only_the_locations_of_the_current_tenant(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($tenantA, ['code' => 'A-1']);
        $this->createLocation($tenantB, ['code' => 'B-1']);
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->getJson(route('inventory.locations.index'))
            ->assertOk()
            ->assertJsonCount(1, 'locations')
            ->assertJsonPath('locations.0.code', 'A-1');
    }
}
