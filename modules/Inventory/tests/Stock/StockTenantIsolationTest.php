<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StockTenantIsolationTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_movement_cannot_be_recorded_at_the_location_of_another_tenant(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB, ['code' => 'B-1']);
        $this->createProduct($tenantB, 'B-SKU');
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $locationB->id]), [
                'product_sku' => 'B-SKU',
                'reason' => 'receipt',
                'quantity' => '1',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('inventory_stock_movements', ['location_id' => $locationB->id]);
    }

    public function test_a_product_of_another_tenant_cannot_be_used(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA, ['code' => 'A-1']);
        $this->createProduct($tenantB, 'B-SKU');
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $locationA->id]), [
                'product_sku' => 'B-SKU',
                'reason' => 'receipt',
                'quantity' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('product_sku');

        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }

    public function test_the_stock_contracts_are_scoped_to_the_current_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA, ['code' => 'A-1']);
        $locationB = $this->createLocation($tenantB, ['code' => 'B-1']);
        [$productA] = $this->createProduct($tenantA, 'A-SKU');
        [$productB] = $this->createProduct($tenantB, 'B-SKU');
        $this->createStockLevel($tenantA, $locationA->id, $productA, '4.000');
        $this->createStockLevel($tenantB, $locationB->id, $productB, '9.000');
        $this->actAsTenant($tenantA);
        $ledger = $this->app->make(StockLedger::class);

        $this->assertSame('4.000', $ledger->level($locationA->id, $productA)?->quantity);
        $this->assertNull($ledger->level($locationB->id, $productB));
        $this->assertCount(1, $ledger->levelsAt($locationA->id));
        $this->assertSame([], $ledger->history($locationB->id, $productB));
    }
}
