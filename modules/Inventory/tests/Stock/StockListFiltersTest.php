<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StockListFiltersTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_the_stock_list_filters_by_search_category_and_status(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $categoryId = (int) DB::table('catalog_categories')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Drinks', 'created_at' => now(), 'updated_at' => now()]);
        [$beans] = $this->createProduct($tenantId, 'COF-1', 'Espresso beans');
        [$tea] = $this->createProduct($tenantId, 'TEA-1', 'Green tea');
        [$water] = $this->createProduct($tenantId, 'WAT-1', 'Spring water');
        DB::table('catalog_products')->whereIn('id', [$beans, $tea])->update(['category_id' => $categoryId]);
        $this->createStockLevel($tenantId, $location->id, $beans, '10.000');
        $this->createStockLevel($tenantId, $location->id, $tea, '0.000');
        $this->createStockLevel($tenantId, $location->id, $water, '2.000');
        DB::table('inventory_stock_thresholds')->insert(['tenant_id' => $tenantId, 'location_id' => $location->id, 'product_id' => $water, 'min_quantity' => '5.000', 'created_at' => now(), 'updated_at' => now()]);
        $this->actAsTenant($tenantId);
        $query = static fn (array $filters): string => route('inventory.stock.index', ['location' => $location->id, ...$filters]);

        $this->actingAs($manager)->get($query([]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 3)->where('pagination.total', 3));
        $this->actingAs($manager)->get($query(['q' => 'espresso']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 1)->where('levels.0.sku', 'COF-1'));
        $this->actingAs($manager)->get($query(['category_id' => $categoryId]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 2));
        $this->actingAs($manager)->get($query(['status' => 'zero']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 1)->where('levels.0.sku', 'TEA-1'));
        $this->actingAs($manager)->get($query(['status' => 'low']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 1)->where('levels.0.sku', 'WAT-1'));
        $this->actingAs($manager)->get($query(['status' => 'in_stock']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 2)->where('filters.status', 'in_stock'));
        $this->actingAs($manager)->get($query(['q' => 'nothing-matches']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 0));
    }

    public function test_the_stock_list_is_paginated_and_tenant_scoped(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $otherLocation = $this->createLocation($otherTenantId);

        for ($index = 1; $index <= 55; $index++) {
            [$productId] = $this->createProduct($tenantId, sprintf('P-%03d', $index), 'Product '.$index);
            $this->createStockLevel($tenantId, $location->id, $productId, '1.000');
        }

        [$foreign] = $this->createProduct($otherTenantId, 'F-1', 'Foreign');
        $this->createStockLevel($otherTenantId, $otherLocation->id, $foreign, '9.000');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('inventory.stock.index', ['location' => $location->id]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 50)->where('pagination.total', 55)->where('pagination.last_page', 2));
        $this->actingAs($manager)->get(route('inventory.stock.index', ['location' => $location->id, 'page' => 2]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 5));
        $this->actingAs($manager)->get(route('inventory.stock.index', ['location' => $location->id, 'q' => 'Foreign']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('levels', 0));
    }
}
