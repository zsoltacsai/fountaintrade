<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Catalog\Tests\Fixtures\ProductCountJob;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductTenantIsolationTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_tenant_a_does_not_see_the_products_of_tenant_b(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createProduct($tenantA, ['name' => 'Alpha product']);
        $this->createProduct($tenantB, ['name' => 'Beta product']);

        $this->actAsTenant($tenantA);

        $response = $this->actingAs($managerA)->get(route('catalog.products.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('products', 1)
                ->where('products.0.name', 'Alpha product'))
            ->assertDontSee('Beta product');
    }

    public function test_tenant_a_cannot_update_or_delete_a_product_of_tenant_b(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->createProduct($tenantB, ['name' => 'Beta product', 'sku' => 'BETA-1']);

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->putJson(route('catalog.products.update', ['product' => $foreign->id]), [
                'sku' => 'HIJACKED',
                'name' => 'Hijacked',
                'type' => ProductType::FinishedGood->value,
            ])
            ->assertNotFound();

        $this->actingAs($managerA)
            ->deleteJson(route('catalog.products.destroy', ['product' => $foreign->id]))
            ->assertNotFound();

        $unchanged = Product::forTenant($tenantB, fn (): Product => Product::query()->findOrFail($foreign->id));

        $this->assertSame('BETA-1', $unchanged->sku);
        $this->assertSame('Beta product', $unchanged->name);
    }

    public function test_the_product_contract_is_scoped_to_the_current_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $category = $this->createCategory($tenantA, 'Coffee');
        $own = $this->createProduct($tenantA, ['sku' => 'ALPHA-1', 'category_id' => $category->id]);
        $foreign = $this->createProduct($tenantB, ['sku' => 'BETA-1']);

        $this->actAsTenant($tenantA);
        $catalog = $this->app->make(ProductCatalog::class);

        $this->assertSame($category->id, $catalog->find($own->id)?->categoryId);
        $this->assertNotNull($catalog->findBySku('ALPHA-1'));
        $this->assertNull($catalog->find($foreign->id));
        $this->assertNull($catalog->findBySku('BETA-1'));
    }

    public function test_a_queued_job_sees_only_the_products_of_its_tenant(): void
    {
        config(['queue.default' => 'sync']);

        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createProduct($tenantA);
        $this->createProduct($tenantA);
        $this->createProduct($tenantB);

        ProductCountJob::reset();

        $this->app->make(ManagesTenantContext::class)->runAs($tenantA, static function (): void {
            ProductCountJob::dispatch();
        });

        $this->assertSame([2], ProductCountJob::$counts);
    }
}
