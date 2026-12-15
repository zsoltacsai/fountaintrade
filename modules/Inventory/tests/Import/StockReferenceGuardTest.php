<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Import;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Inventory\Import\StockReferenceGuard;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StockReferenceGuardTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_product_without_any_stock_reference_is_not_referenced(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$productId] = $this->createProduct($tenantId, 'FREE-1');
        $this->actAsTenant($tenantId);

        $this->assertFalse((new StockReferenceGuard)->isReferenced('products', $productId));
        $this->assertFalse((new StockReferenceGuard)->isReferenced('customers', $productId));
    }

    public function test_a_stock_level_blocks_the_deletion(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'LEVEL-1');
        $this->createStockLevel($tenantId, $location->id, $productId, '1.000');
        $this->actAsTenant($tenantId);

        $this->assertTrue((new StockReferenceGuard)->isReferenced('products', $productId));
    }

    public function test_a_low_stock_threshold_blocks_the_deletion(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'THRESHOLD-1');
        DB::table('inventory_stock_thresholds')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $location->id,
            'product_id' => $productId,
            'min_quantity' => '2.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsTenant($tenantId);

        $this->assertTrue((new StockReferenceGuard)->isReferenced('products', $productId));
    }

    public function test_a_stocktake_line_blocks_the_deletion(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COUNT-1');
        $this->actAsTenant($tenantId);
        $takes = $this->app->make(StockTakes::class);
        $take = $takes->open($location->id);
        $takes->count($take->id, $productId, '3');

        $this->assertTrue((new StockReferenceGuard)->isReferenced('products', $productId));
    }
}
