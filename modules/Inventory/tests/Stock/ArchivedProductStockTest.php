<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ArchivedProductStockTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_an_archived_product_accepts_only_decreasing_movements(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);
        $ledger->record(new StockMovementInput($location->id, $productId, '5', StockMovementReason::Receipt));

        DB::table('catalog_products')->where('id', $productId)->update(['deleted_at' => now()]);

        $ledger->record(new StockMovementInput($location->id, $productId, '-2', StockMovementReason::Issue));
        $this->assertSame('3.000', $ledger->level($location->id, $productId)?->quantity);

        $this->expectException(ProductNotInCatalog::class);
        $ledger->record(new StockMovementInput($location->id, $productId, '1', StockMovementReason::Receipt));
    }

    public function test_the_tenant_purge_removes_the_stock_data_before_the_locations(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createLocation($otherTenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $this->app->make(StockLedger::class)->record(new StockMovementInput($location->id, $productId, '4', StockMovementReason::Receipt));

        $removed = $this->app->make(TenantDataPurge::class)->purge($tenantId);

        $this->assertGreaterThanOrEqual(3, $removed['inventory']);
        $this->assertSame(0, DB::table('inventory_locations')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('inventory_stock_levels')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('inventory_locations')->where('tenant_id', $otherTenantId)->count());
    }
}
