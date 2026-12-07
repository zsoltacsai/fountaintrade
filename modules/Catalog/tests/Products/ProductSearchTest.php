<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Catalog\Models\ProductBrand;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductSearchTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_the_list_filters_by_name_sku_and_barcode(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $beans = $this->createProduct($tenantId, ['sku' => 'COF-1', 'name' => 'Espresso beans']);
        $this->createProduct($tenantId, ['sku' => 'TEA-1', 'name' => 'Green tea']);
        ProductBarcode::forTenant($tenantId, static fn (): ProductBarcode => ProductBarcode::query()->create([
            'product_id' => $beans->id,
            'barcode' => '5998000000011',
            'barcode_key' => '05998000000011',
            'is_primary' => true,
        ]));
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('catalog.products.index', ['q' => 'espresso']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'COF-1')->where('filters.q', 'espresso'));
        $this->actingAs($manager)->get(route('catalog.products.index', ['q' => 'tea-1']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'TEA-1'));
        $this->actingAs($manager)->get(route('catalog.products.index', ['q' => '5998000000011']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'COF-1'));
        $this->actingAs($manager)->get(route('catalog.products.index', ['q' => '%']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 0));
    }

    public function test_the_list_filters_by_category_and_active_state(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $category = $this->createCategory($tenantId, 'Drinks');
        $this->createProduct($tenantId, ['sku' => 'A', 'name' => 'A', 'category_id' => $category->id]);
        $this->createProduct($tenantId, ['sku' => 'B', 'name' => 'B', 'category_id' => $category->id, 'active' => false]);
        $this->createProduct($tenantId, ['sku' => 'C', 'name' => 'C']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('catalog.products.index', ['category_id' => $category->id]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 2));
        $this->actingAs($manager)->get(route('catalog.products.index', ['category_id' => $category->id, 'active' => '0']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'B'));
    }

    public function test_the_list_is_paginated(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $rows = [];

        for ($index = 1; $index <= 55; $index++) {
            $rows[] = [
                'tenant_id' => $tenantId,
                'sku' => sprintf('P-%03d', $index),
                'name' => sprintf('Product %03d', $index),
                'type' => 'finished_good',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('catalog_products')->insert($rows);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('catalog.products.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('products', 50)
                ->where('pagination.total', 55)
                ->where('pagination.last_page', 2));
        $this->actingAs($manager)->get(route('catalog.products.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('products', 5)
                ->where('pagination.page', 2)
                ->where('products.0.sku', 'P-051'));
    }

    public function test_the_contract_resolves_many_products_and_searches_within_the_tenant(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $first = $this->createProduct($tenantId, ['sku' => 'M-1', 'name' => 'Mug blue']);
        $second = $this->createProduct($tenantId, ['sku' => 'M-2', 'name' => 'Mug red']);
        $foreign = $this->createProduct($otherTenantId, ['sku' => 'M-3', 'name' => 'Mug green']);
        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductCatalog::class);

        $many = $catalog->findMany([$first->id, $second->id, $first->id, $foreign->id, 999999]);

        $this->assertSame([$first->id, $second->id], array_keys($many));
        $this->assertSame('Mug red', $many[$second->id]->name);
        $this->assertSame([], $catalog->findMany([]));
        $this->assertSame(['M-1', 'M-2'], array_map(static fn ($data): string => $data->sku, $catalog->search('mug')));
        $this->assertCount(1, $catalog->search('mug', 1));
        $this->assertSame([], $catalog->search('   '));
    }

    public function test_the_list_filters_by_brand_and_type(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $brand = ProductBrand::forTenant($tenantId, static fn (): ProductBrand => ProductBrand::query()->create(['name' => 'Acme']));
        $this->createProduct($tenantId, ['sku' => 'A', 'name' => 'A', 'brand_id' => $brand->id]);
        $this->createProduct($tenantId, ['sku' => 'B', 'name' => 'B', 'brand_id' => $brand->id, 'type' => ProductType::RawMaterial]);
        $this->createProduct($tenantId, ['sku' => 'C', 'name' => 'C']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('catalog.products.index', ['brand_id' => $brand->id]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 2)->where('filters.brand_id', $brand->id));
        $this->actingAs($manager)->get(route('catalog.products.index', ['brand_id' => $brand->id, 'type' => 'raw_material']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'B')->where('filters.type', 'raw_material'));
        $this->actingAs($manager)->get(route('catalog.products.index', ['type' => 'bogus']))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 3)->where('filters.type', null));
    }
}
