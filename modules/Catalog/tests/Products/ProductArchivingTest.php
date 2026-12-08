<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Contracts\ProductVariantCatalog;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductArchivingTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_archiving_hides_the_product_and_restoring_brings_it_back(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['sku' => 'ARC-1', 'name' => 'Archive me']);
        $this->createProduct($tenantId, ['sku' => 'LIVE-1', 'name' => 'Stay']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))
            ->assertOk()->assertJson(['archived' => true]);

        $this->actingAs($manager)->get(route('catalog.products.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'LIVE-1'));
        $this->actingAs($manager)->get(route('catalog.products.index', ['archived' => 1]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'ARC-1')->where('products.0.archived', true)->where('filters.archived', true));

        $this->actingAs($manager)->postJson(route('catalog.products.restore', ['product' => $product->id]))->assertOk();

        $this->actingAs($manager)->get(route('catalog.products.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 2));
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.product.archived', 'subject_id' => $product->id]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.product.restored', 'subject_id' => $product->id]);
    }

    public function test_the_archived_view_ignores_the_active_filter(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['sku' => 'ARC-F', 'active' => false]);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))->assertOk();

        $this->actingAs($manager)->get(route('catalog.products.index', ['archived' => 1, 'active' => 1]))
            ->assertInertia(fn (Assert $page): Assert => $page->has('products', 1)->where('products.0.sku', 'ARC-F')->where('filters.active', null));
    }

    public function test_an_archived_product_keeps_its_sku_and_barcode_reserved_and_cannot_be_edited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['sku' => 'ARC-2']);
        ProductBarcode::forTenant($tenantId, static fn (): ProductBarcode => ProductBarcode::query()->create([
            'product_id' => $product->id,
            'barcode' => '5998000000011',
            'barcode_key' => '05998000000011',
            'is_primary' => true,
        ]));
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))->assertOk();

        $this->actingAs($manager)->postJson(route('catalog.products.store'), ['sku' => 'ARC-2', 'name' => 'Again', 'type' => ProductType::FinishedGood->value])
            ->assertUnprocessable()->assertJsonValidationErrors('sku');
        $this->actingAs($manager)->postJson(route('catalog.products.store'), ['sku' => 'NEW-2', 'name' => 'Again', 'type' => ProductType::FinishedGood->value, 'barcode' => '5998000000011'])
            ->assertUnprocessable()->assertJsonValidationErrors('barcode');
        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), ['sku' => 'ARC-2', 'name' => 'Edit', 'type' => ProductType::FinishedGood->value])
            ->assertNotFound();
    }

    public function test_only_managers_of_the_same_tenant_can_archive_or_restore(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId, $other] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))->assertOk();

        $this->actAsTenant($otherTenantId);
        $this->actingAs($other)->postJson(route('catalog.products.restore', ['product' => $product->id]))->assertNotFound();

        $cashier = User::factory()->create();
        $this->joinCatalogTenant($tenantId, $cashier, SystemRole::Cashier);
        $this->actAsTenant($tenantId);
        $this->actingAs($cashier)->postJson(route('catalog.products.restore', ['product' => $product->id]))->assertForbidden();
        $this->assertNotNull(Product::withoutTenantScope()->onlyTrashed()->find($product->id));
    }

    public function test_the_catalog_contract_marks_archived_products_inactive_and_hides_them_from_search(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['sku' => 'ARC-3', 'name' => 'Searchable']);
        $variant = $this->createVariant($tenantId, $product);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))->assertOk();

        $catalog = $this->app->make(ProductCatalog::class);
        $found = $catalog->findBySku('ARC-3');

        $this->assertNotNull($found);
        $this->assertTrue($found->archived);
        $this->assertFalse($found->active);
        $this->assertTrue($catalog->find($product->id)->archived);
        $this->assertArrayHasKey($product->id, $catalog->findMany([$product->id]));
        $this->assertSame([], $catalog->search('Searchable'));
        $this->assertFalse($this->app->make(ProductVariantCatalog::class)->find($variant->id)->active);
    }

    public function test_the_tenant_purge_removes_the_catalog_rows_of_the_tenant_only(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $category = $this->createCategory($tenantId);
        $product = $this->createProduct($tenantId, ['category_id' => $category->id]);
        $this->createVariant($tenantId, $product);
        $keep = $this->createProduct($otherTenantId);
        $this->createCategory($otherTenantId);
        $this->actAsTenant($tenantId);
        $product->delete();

        $removed = $this->app->make(TenantDataPurge::class)->purge($tenantId);

        $this->assertGreaterThanOrEqual(3, $removed['catalog']);
        $this->assertSame(0, DB::table('catalog_products')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('catalog_categories')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('catalog_product_variants')->where('tenant_id', $tenantId)->count());
        $this->assertNotNull(Product::withoutTenantScope()->find($keep->id));
        $this->assertSame(1, DB::table('catalog_categories')->where('tenant_id', $otherTenantId)->count());
    }
}
