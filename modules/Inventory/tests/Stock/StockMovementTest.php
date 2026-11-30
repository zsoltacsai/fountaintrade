<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StockMovementTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_receipt_records_the_movement_the_level_and_the_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'COF-500', 'Coffee beans');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'receipt',
                'quantity' => '5',
                'note' => 'Delivery',
            ])
            ->assertCreated()
            ->assertJsonPath('movement.quantity', '5.000')
            ->assertJsonPath('movement.reason', 'receipt');

        $this->assertDatabaseHas('inventory_stock_levels', [
            'tenant_id' => $tenantId,
            'location_id' => $location->id,
            'quantity' => '5.000',
        ]);
    }

    public function test_an_issue_reduces_the_stock_level(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-500');
        $this->createStockLevel($tenantId, $location->id, $productId, '5.000');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'issue',
                'quantity' => '2',
            ])
            ->assertCreated()
            ->assertJsonPath('movement.quantity', '-2.000');

        $this->assertDatabaseHas('inventory_stock_levels', [
            'location_id' => $location->id,
            'product_id' => $productId,
            'quantity' => '3.000',
        ]);
    }

    public function test_an_issue_cannot_push_the_stock_level_below_zero(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-500');
        $this->createStockLevel($tenantId, $location->id, $productId, '1.000');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'issue',
                'quantity' => '2',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');

        $this->assertDatabaseHas('inventory_stock_levels', [
            'location_id' => $location->id,
            'product_id' => $productId,
            'quantity' => '1.000',
        ]);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }

    public function test_a_zero_quantity_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'COF-500');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'adjustment',
                'quantity' => '0',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');
    }

    public function test_a_comma_decimal_separator_is_accepted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'COF-500');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'receipt',
                'quantity' => '1,5',
            ])
            ->assertCreated()
            ->assertJsonPath('movement.quantity', '1.500');

        $this->assertDatabaseHas('inventory_stock_levels', ['quantity' => '1.500']);
    }

    public function test_an_unknown_product_sku_is_a_validation_error(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'MISSING',
                'reason' => 'receipt',
                'quantity' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('product_sku');
    }

    public function test_an_inactive_location_is_not_selectable_and_rejects_movements(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $active = $this->createLocation($tenantId, ['code' => 'A-1', 'name' => 'Alpha']);
        $inactive = $this->createLocation($tenantId, ['code' => 'Z-1', 'name' => 'Zeta', 'active' => false]);
        $this->createProduct($tenantId, 'COF-500');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('inventory.stock.index', ['location' => $inactive->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/Stock')
                ->has('locations', 1)
                ->where('locations.0.id', $active->id)
                ->where('location.id', $active->id));

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $inactive->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'receipt',
                'quantity' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('location');

        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }

    public function test_the_stock_page_lists_the_latest_movements_first(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'COF-500');
        $this->actAsTenant($tenantId);

        foreach ([['receipt', '1'], ['issue', '1'], ['adjustment', '2']] as [$reason, $quantity]) {
            $this->actingAs($manager)
                ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                    'product_sku' => 'COF-500',
                    'reason' => $reason,
                    'quantity' => $quantity,
                ])
                ->assertCreated();
        }

        $this->actingAs($manager)
            ->get(route('inventory.stock.index', ['location' => $location->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/Stock')
                ->has('movements', 3)
                ->where('movements.0.quantity', '2.000')
                ->where('movements.2.quantity', '1.000')
                ->has('levels', 1)
                ->where('levels.0.quantity', '2.000'));
    }

    public function test_a_cashier_has_no_inventory_access(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'COF-500');
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)
            ->getJson(route('inventory.stock.index'))
            ->assertForbidden();

        $this->actingAs($cashier)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'receipt',
                'quantity' => '1',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }

    public function test_a_stock_quantity_overflow_is_a_validation_error(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-500');
        $this->createStockLevel($tenantId, $location->id, $productId, '999999999.999');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
                'product_sku' => 'COF-500',
                'reason' => 'receipt',
                'quantity' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');

        $this->assertDatabaseHas('inventory_stock_levels', [
            'location_id' => $location->id,
            'product_id' => $productId,
            'quantity' => '999999999.999',
        ]);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }
}
