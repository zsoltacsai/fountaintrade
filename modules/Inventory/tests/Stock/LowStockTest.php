<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Events\LowStockReached;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class LowStockTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_manager_sets_and_clears_a_minimum_with_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-500');
        $this->actAsTenant($tenantId);
        $url = route('inventory.low-stock.update', ['location' => $location->id]);

        $this->actingAs($manager)->putJson($url, ['product_sku' => 'COF-500', 'min_quantity' => '2,5'])
            ->assertOk()->assertJsonPath('min_quantity', '2.500');
        $this->assertDatabaseHas('inventory_stock_thresholds', ['tenant_id' => $tenantId, 'location_id' => $location->id, 'product_id' => $productId, 'min_quantity' => '2.500']);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'inventory.stock.threshold_changed', 'tenant_id' => $tenantId, 'actor_id' => $manager->id]);

        $this->actingAs($manager)->putJson($url, ['product_sku' => 'COF-500', 'min_quantity' => '4'])->assertOk();
        $this->assertSame('4.000', $this->app->make(LowStockMonitor::class)->threshold($location->id, $productId));

        $this->actingAs($manager)->putJson($url, ['product_sku' => 'COF-500', 'min_quantity' => null])->assertOk()->assertJsonPath('min_quantity', null);
        $this->assertDatabaseCount('inventory_stock_thresholds', 0);
    }

    public function test_invalid_minimums_unknown_products_and_inactive_locations_are_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $inactive = $this->createLocation($tenantId, ['active' => false]);
        $this->createProduct($tenantId, 'COF-500');
        $this->actAsTenant($tenantId);
        $url = route('inventory.low-stock.update', ['location' => $location->id]);

        $this->actingAs($manager)->putJson($url, ['product_sku' => 'COF-500', 'min_quantity' => '-1'])->assertUnprocessable()->assertJsonValidationErrors('min_quantity');
        $this->actingAs($manager)->putJson($url, ['product_sku' => 'COF-500', 'min_quantity' => '1.2345'])->assertUnprocessable()->assertJsonValidationErrors('min_quantity');
        $this->actingAs($manager)->putJson($url, ['product_sku' => 'NOPE', 'min_quantity' => '1'])->assertUnprocessable()->assertJsonValidationErrors('product_sku');
        $this->actingAs($manager)->putJson(route('inventory.low-stock.update', ['location' => $inactive->id]), ['product_sku' => 'COF-500', 'min_quantity' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->assertDatabaseCount('inventory_stock_thresholds', 0);
    }

    public function test_the_report_lists_products_at_or_below_the_minimum_with_days_of_cover(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$low] = $this->createProduct($tenantId, 'LOW-1', 'Low item');
        [$ok] = $this->createProduct($tenantId, 'OK-1', 'Fine item');
        [$never] = $this->createProduct($tenantId, 'NEVER-1', 'Never stocked');
        $this->createStockLevel($tenantId, $location->id, $low, '3.000');
        $this->createStockLevel($tenantId, $location->id, $ok, '50.000');
        DB::table('inventory_stock_movements')->insert([
            'tenant_id' => $tenantId, 'location_id' => $location->id, 'product_id' => $low,
            'quantity' => '-30.000', 'reason' => 'issue', 'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
        ]);
        DB::table('inventory_stock_movements')->insert([
            'tenant_id' => $tenantId, 'location_id' => $location->id, 'product_id' => $low,
            'quantity' => '-60.000', 'reason' => 'issue', 'created_at' => now()->subDays(60), 'updated_at' => now()->subDays(60),
        ]);
        $this->actAsTenant($tenantId);
        $monitor = $this->app->make(LowStockMonitor::class);
        $monitor->setThreshold($location->id, $low, '5');
        $monitor->setThreshold($location->id, $ok, '5');
        $monitor->setThreshold($location->id, $never, '1');

        $this->actingAs($manager)->getJson(route('inventory.low-stock.index', ['location' => $location->id]))
            ->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.sku', 'LOW-1')
            ->assertJsonPath('items.0.quantity', '3.000')
            ->assertJsonPath('items.0.shortage', '2.000')
            ->assertJsonPath('items.0.average_daily_outflow', '1.000')
            ->assertJsonPath('items.0.days_of_cover', 3)
            ->assertJsonPath('items.1.sku', 'NEVER-1')
            ->assertJsonPath('items.1.quantity', '0.000')
            ->assertJsonPath('items.1.days_of_cover', null);

        $this->actingAs($manager)->get(route('inventory.low-stock.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->component('inventory/LowStock')->has('items', 2)->where('canManage', true));
    }

    public function test_the_most_urgent_items_are_ordered_by_stock_relative_to_the_minimum_and_limited_in_the_database(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $otherLocation = $this->createLocation($otherTenantId);
        $levels = ['A-HALF' => ['4.000', '8'], 'B-EMPTY' => [null, '2'], 'C-ALMOST' => ['9.000', '10'], 'D-QUARTER' => ['1.000', '4'], 'E-FINE' => ['50.000', '5']];

        foreach ($levels as $sku => [$quantity, $minimum]) {
            [$productId] = $this->createProduct($tenantId, $sku, $sku);

            if ($quantity !== null) {
                $this->createStockLevel($tenantId, $location->id, $productId, $quantity);
            }

            $this->actAsTenant($tenantId);
            $this->app->make(LowStockMonitor::class)->setThreshold($location->id, $productId, $minimum);
        }

        [$foreignProduct] = $this->createProduct($otherTenantId, 'FOREIGN', 'Foreign');
        $this->actAsTenant($otherTenantId);
        $this->app->make(LowStockMonitor::class)->setThreshold($otherLocation->id, $foreignProduct, '5');

        $this->actAsTenant($tenantId);
        $summary = $this->app->make(LowStockMonitor::class)->mostUrgent(3);

        $this->assertSame(4, $summary->total);
        $skus = DB::table('catalog_products')->pluck('sku', 'id');
        $this->assertSame(
            ['B-EMPTY', 'D-QUARTER', 'A-HALF'],
            array_map(static fn ($item): string => (string) $skus[$item->productId], $summary->items),
        );
        $this->assertSame([], $this->app->make(LowStockMonitor::class)->mostUrgent(0)->items);
    }

    public function test_crossing_the_minimum_dispatches_the_low_stock_event_once(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-500');
        $this->createStockLevel($tenantId, $location->id, $productId, '10.000');
        $this->actAsTenant($tenantId);
        $this->app->make(LowStockMonitor::class)->setThreshold($location->id, $productId, '4');
        $ledger = $this->app->make(StockLedger::class);
        Event::fake([LowStockReached::class]);

        $issue = static fn (string $quantity): StockMovementInput => new StockMovementInput($location->id, $productId, $quantity, StockMovementReason::Issue);

        $ledger->record($issue('-3'));
        Event::assertNotDispatched(LowStockReached::class);

        $ledger->record($issue('-3'));
        Event::assertDispatchedTimes(LowStockReached::class, 1);
        Event::assertDispatched(LowStockReached::class, static fn (LowStockReached $event): bool => $event->quantity === '4.000' && $event->minQuantity === '4.000' && $event->productId === $productId);

        $ledger->record($issue('-1'));
        Event::assertDispatchedTimes(LowStockReached::class, 1);
    }

    public function test_thresholds_are_tenant_isolated_and_a_cashier_is_forbidden(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        [$productA] = $this->createProduct($tenantA, 'SAME-1');
        [$productB] = $this->createProduct($tenantB, 'SAME-1');
        $this->actAsTenant($tenantA);
        $this->app->make(LowStockMonitor::class)->setThreshold($locationA->id, $productA, '9');

        $this->actAsTenant($tenantB);
        $monitor = $this->app->make(LowStockMonitor::class);
        $this->assertNull($monitor->threshold($locationA->id, $productA));
        $this->assertSame([], $monitor->lowStock());
        $this->actingAs($otherManager)->putJson(route('inventory.low-stock.update', ['location' => $locationA->id]), ['product_sku' => 'SAME-1', 'min_quantity' => '1'])->assertNotFound();
        $this->assertNotSame($productA, $productB);

        $cashier = User::factory()->create();
        $this->joinInventoryTenant($tenantA, $cashier, SystemRole::Cashier);
        $this->actAsTenant($tenantA);
        $this->actingAs($cashier)->getJson(route('inventory.low-stock.index'))->assertForbidden();
        $this->actingAs($cashier)->putJson(route('inventory.low-stock.update', ['location' => $locationA->id]), ['product_sku' => 'SAME-1', 'min_quantity' => '1'])->assertForbidden();
        $this->assertSame($locationB->tenant_id, $tenantB);
    }
}
