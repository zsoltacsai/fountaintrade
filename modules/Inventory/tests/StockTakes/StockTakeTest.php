<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\StockTakes;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StockTakeTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_stocktake_books_the_counted_differences_as_corrections(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1', 'Coffee');
        [$tea] = $this->createProduct($tenantId, 'TEA-1', 'Tea');
        [$mug] = $this->createProduct($tenantId, 'MUG-1', 'Mug');
        $this->createStockLevel($tenantId, $location->id, $coffee, '10.000');
        $this->createStockLevel($tenantId, $location->id, $tea, '4.000');
        $this->createStockLevel($tenantId, $location->id, $mug, '7.000');
        $this->actAsTenant($tenantId);

        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id, 'note' => 'Year end'])
            ->assertCreated()->json('stock_take.id');
        $count = route('inventory.stock-takes.count', ['stockTake' => $id]);

        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '8,5'])->assertOk();
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'TEA-1', 'counted_quantity' => '4'])->assertOk();
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '9'])->assertOk();

        $this->actingAs($manager)->getJson(route('inventory.stock-takes.show', ['stockTake' => $id]))
            ->assertOk()
            ->assertJsonCount(2, 'stock_take.lines')
            ->assertJsonPath('stock_take.lines.0.sku', 'COF-1')
            ->assertJsonPath('stock_take.lines.0.expected_quantity', '10.000')
            ->assertJsonPath('stock_take.lines.0.variance', '-1.000');

        $this->actingAs($manager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $id]))
            ->assertOk()->assertJsonPath('stock_take.status', 'completed');

        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $location->id, 'product_id' => $coffee, 'quantity' => '9.000']);
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $location->id, 'product_id' => $tea, 'quantity' => '4.000']);
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $location->id, 'product_id' => $mug, 'quantity' => '7.000']);
        $this->assertDatabaseHas('inventory_stock_movements', ['location_id' => $location->id, 'product_id' => $coffee, 'quantity' => '-1.000', 'reason' => 'adjustment', 'note' => 'Stocktake #'.$id]);
        $this->assertDatabaseMissing('inventory_stock_movements', ['product_id' => $tea]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'inventory.stocktake.completed', 'tenant_id' => $tenantId, 'actor_id' => $manager->id]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'inventory.stocktake.open', 'tenant_id' => $tenantId]);

        $this->actingAs($manager)->postJson($count, ['product_sku' => 'MUG-1', 'counted_quantity' => '1'])->assertUnprocessable();
        $this->actingAs($manager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $id]))->assertUnprocessable();
    }

    public function test_movements_after_the_count_are_preserved(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        $this->createStockLevel($tenantId, $location->id, $coffee, '10.000');
        $this->actAsTenant($tenantId);
        $takes = $this->app->make(StockTakes::class);

        $take = $takes->open($location->id);
        $takes->count($take->id, $coffee, '8');
        $this->app->make(StockLedger::class)->record(new StockMovementInput($location->id, $coffee, '-3', StockMovementReason::Issue));
        $takes->complete($take->id);

        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $location->id, 'product_id' => $coffee, 'quantity' => '5.000']);
    }

    public function test_only_one_stocktake_can_be_open_per_location_and_cancelling_changes_nothing(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $inactive = $this->createLocation($tenantId, ['active' => false]);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        $this->createStockLevel($tenantId, $location->id, $coffee, '10.000');
        $this->actAsTenant($tenantId);
        $url = route('inventory.stock-takes.store');

        $id = $this->actingAs($manager)->postJson($url, ['location_id' => $location->id])->assertCreated()->json('stock_take.id');
        $this->actingAs($manager)->postJson($url, ['location_id' => $location->id])->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->actingAs($manager)->postJson($url, ['location_id' => $inactive->id])->assertUnprocessable()->assertJsonValidationErrors('location_id');

        $this->actingAs($manager)->postJson(route('inventory.stock-takes.count', ['stockTake' => $id]), ['product_sku' => 'COF-1', 'counted_quantity' => '1'])->assertOk();
        $this->actingAs($manager)->postJson(route('inventory.stock-takes.cancel', ['stockTake' => $id]))->assertOk()->assertJsonPath('stock_take.status', 'cancelled');

        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $location->id, 'product_id' => $coffee, 'quantity' => '10.000']);
        $this->actingAs($manager)->postJson($url, ['location_id' => $location->id])->assertCreated();
    }

    public function test_invalid_counts_and_empty_stocktakes_are_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'COF-1');
        $this->actAsTenant($tenantId);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id])->json('stock_take.id');
        $count = route('inventory.stock-takes.count', ['stockTake' => $id]);

        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '-2'])->assertUnprocessable()->assertJsonValidationErrors('counted_quantity');
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '1.2345'])->assertUnprocessable()->assertJsonValidationErrors('counted_quantity');
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'NOPE', 'counted_quantity' => '1'])->assertUnprocessable()->assertJsonValidationErrors('product_sku');
        $this->actingAs($manager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $id]))->assertUnprocessable()->assertJsonValidationErrors('stock_take');
    }

    public function test_a_product_can_be_counted_by_its_barcode_and_recounting_overwrites(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1', 'Coffee');
        $this->createStockLevel($tenantId, $location->id, $coffee, '10.000');
        $this->addBarcode($tenantId, $coffee, '5901234123457');
        $this->actAsTenant($tenantId);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id])->json('stock_take.id');
        $count = route('inventory.stock-takes.count', ['stockTake' => $id]);

        $this->actingAs($manager)->postJson($count, ['product_sku' => ' 5901234123457 ', 'counted_quantity' => '8'])->assertOk();
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '9,5'])->assertOk();

        $this->actingAs($manager)->getJson(route('inventory.stock-takes.show', ['stockTake' => $id]))
            ->assertOk()
            ->assertJsonCount(1, 'stock_take.lines')
            ->assertJsonPath('stock_take.lines.0.sku', 'COF-1')
            ->assertJsonPath('stock_take.lines.0.counted_quantity', '9.500');
    }

    public function test_a_code_that_is_one_products_sku_and_anothers_barcode_is_rejected_as_ambiguous(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$first] = $this->createProduct($tenantId, '12345678', 'First');
        [$second] = $this->createProduct($tenantId, 'SECOND-1', 'Second');
        $this->createStockLevel($tenantId, $location->id, $first, '3.000');
        $this->createStockLevel($tenantId, $location->id, $second, '3.000');
        $this->addBarcode($tenantId, $second, '12345678');
        $this->actAsTenant($tenantId);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id])->json('stock_take.id');
        $count = route('inventory.stock-takes.count', ['stockTake' => $id]);

        $this->actingAs($manager)->postJson($count, ['product_sku' => '12345678', 'counted_quantity' => '1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_sku');
        $this->actingAs($manager)->getJson(route('inventory.stock-takes.show', ['stockTake' => $id]))
            ->assertJsonCount(0, 'stock_take.lines');

        $this->actingAs($manager)->postJson($count, ['product_sku' => 'SECOND-1', 'counted_quantity' => '1'])->assertOk();
    }

    public function test_a_barcode_of_another_tenant_is_not_found(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$foreign] = $this->createProduct($otherTenantId, 'FOREIGN-1', 'Foreign');
        $this->addBarcode($otherTenantId, $foreign, '5901234123457');
        $this->actAsTenant($tenantId);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id])->json('stock_take.id');

        $this->actingAs($manager)->postJson(route('inventory.stock-takes.count', ['stockTake' => $id]), ['product_sku' => '5901234123457', 'counted_quantity' => '1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_sku');
    }

    public function test_a_conflicting_correction_rolls_the_completion_back(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        [$tea] = $this->createProduct($tenantId, 'TEA-1');
        $this->createStockLevel($tenantId, $location->id, $coffee, '10.000');
        $this->createStockLevel($tenantId, $location->id, $tea, '2.000');
        $this->actAsTenant($tenantId);
        $takes = $this->app->make(StockTakes::class);
        $ledger = $this->app->make(StockLedger::class);

        $take = $takes->open($location->id);
        $takes->count($take->id, $coffee, '12');
        $takes->count($take->id, $tea, '0');
        $ledger->record(new StockMovementInput($location->id, $tea, '-2', StockMovementReason::Issue));

        $this->actingAs($manager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $take->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('stock_take');

        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $location->id, 'product_id' => $coffee, 'quantity' => '10.000']);
        $this->assertSame('open', $takes->find($take->id)?->status->value);
    }

    public function test_completing_a_stocktake_with_an_unavailable_product_is_a_validation_error_and_the_line_can_be_removed(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        [$tea] = $this->createProduct($tenantId, 'TEA-1');
        $this->createStockLevel($tenantId, $location->id, $coffee, '10.000');
        $this->createStockLevel($tenantId, $location->id, $tea, '4.000');
        $this->actAsTenant($tenantId);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id])->json('stock_take.id');
        $count = route('inventory.stock-takes.count', ['stockTake' => $id]);
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '12'])->assertOk();
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'TEA-1', 'counted_quantity' => '3'])->assertOk();

        DB::table('catalog_products')->where('id', $coffee)->update(['deleted_at' => now()]);

        $response = $this->actingAs($manager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $id]))
            ->assertUnprocessable()->assertJsonValidationErrors('stock_take');
        $this->assertStringContainsString('COF-1', (string) $response->json('errors.stock_take.0'));
        $this->assertSame('open', $this->app->make(StockTakes::class)->find($id)?->status->value);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $tea, 'quantity' => '4.000']);

        $this->actingAs($manager)->deleteJson(route('inventory.stock-takes.lines.destroy', ['stockTake' => $id, 'product' => $coffee]))->assertOk()->assertJsonPath('line_count', 1);
        $this->actingAs($manager)->deleteJson(route('inventory.stock-takes.lines.destroy', ['stockTake' => $id, 'product' => $coffee]))->assertNotFound();
        $this->actingAs($manager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $id]))->assertOk();
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $tea, 'quantity' => '3.000']);
    }

    public function test_an_archived_product_cannot_be_counted_above_its_stock_and_lines_of_closed_stocktakes_cannot_be_removed(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        $this->createStockLevel($tenantId, $location->id, $coffee, '10.000');
        $this->actAsTenant($tenantId);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id])->json('stock_take.id');
        $count = route('inventory.stock-takes.count', ['stockTake' => $id]);

        DB::table('catalog_products')->where('id', $coffee)->update(['deleted_at' => now()]);

        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '12'])->assertUnprocessable()->assertJsonValidationErrors('counted_quantity');
        $this->actingAs($manager)->postJson($count, ['product_sku' => 'COF-1', 'counted_quantity' => '9'])->assertOk();
        $this->actingAs($manager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $id]))->assertOk();
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $coffee, 'quantity' => '9.000']);

        $this->actingAs($manager)->deleteJson(route('inventory.stock-takes.lines.destroy', ['stockTake' => $id, 'product' => $coffee]))
            ->assertUnprocessable()->assertJsonValidationErrors('stock_take');
    }

    public function test_a_cashier_cannot_remove_a_stocktake_line(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        $this->actAsTenant($tenantId);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $location->id])->json('stock_take.id');
        $this->actingAs($manager)->postJson(route('inventory.stock-takes.count', ['stockTake' => $id]), ['product_sku' => 'COF-1', 'counted_quantity' => '1'])->assertOk();
        $cashier = User::factory()->create();
        $this->joinInventoryTenant($tenantId, $cashier, SystemRole::Cashier);
        $this->actAsTenant($tenantId);
        $this->app->forgetScopedInstances();

        $this->actingAs($cashier)->deleteJson(route('inventory.stock-takes.lines.destroy', ['stockTake' => $id, 'product' => $coffee]))->assertForbidden();
    }

    public function test_stocktakes_are_tenant_isolated_and_a_cashier_is_forbidden(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantA);
        $id = $this->actingAs($manager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $locationA->id])->json('stock_take.id');

        $this->actAsTenant($tenantB);
        $this->app->forgetScopedInstances();
        $this->actingAs($otherManager)->getJson(route('inventory.stock-takes.show', ['stockTake' => $id]))->assertNotFound();
        $this->actingAs($otherManager)->postJson(route('inventory.stock-takes.complete', ['stockTake' => $id]))->assertNotFound();
        $this->actingAs($otherManager)->postJson(route('inventory.stock-takes.store'), ['location_id' => $locationA->id])->assertNotFound();
        $this->actingAs($otherManager)->get(route('inventory.stock-takes.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->component('inventory/StockTakes')->has('stock_takes', 0));
        $this->assertSame($tenantB, $locationB->tenant_id);

        $cashier = User::factory()->create();
        $this->joinInventoryTenant($tenantA, $cashier, SystemRole::Cashier);
        $this->actAsTenant($tenantA);
        $this->app->forgetScopedInstances();
        $this->actingAs($cashier)->getJson(route('inventory.stock-takes.index'))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('inventory.stock-takes.store'), ['location_id' => $locationA->id])->assertForbidden();
    }

    private function addBarcode(int $tenantId, int $productId, string $barcode): void
    {
        DB::table('catalog_product_barcodes')->insert([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'barcode' => $barcode,
            'barcode_key' => str_pad($barcode, 14, '0', STR_PAD_LEFT),
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
