<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Categories;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProductCategoryTenantIsolationTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_a_tenant_cannot_update_or_delete_another_tenants_category(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $category = $this->createCategory($tenantB, 'Foreign category');
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->putJson(route('catalog.categories.update', ['category' => $category->id]), ['name' => 'Changed'])
            ->assertNotFound();

        $this->actingAs($managerA)
            ->deleteJson(route('catalog.categories.destroy', ['category' => $category->id]))
            ->assertNotFound();

        $unchanged = ProductCategory::forTenant($tenantB, fn (): ProductCategory => ProductCategory::query()->findOrFail($category->id));
        $this->assertSame('Foreign category', $unchanged->name);
    }

    public function test_a_tenant_cannot_assign_a_product_to_another_tenants_category(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignCategory = $this->createCategory($tenantB, 'Foreign category');
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->post(route('catalog.products.store'), [
                'sku' => 'CROSS-TENANT',
                'name' => 'Attempted product',
                'type' => 'finished_good',
                'category_id' => $foreignCategory->id,
            ])
            ->assertSessionHasErrors('category_id');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_model_writes_reject_another_tenants_category(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignCategory = $this->createCategory($tenantB, 'Foreign category');

        $this->expectException(ModelNotFoundException::class);

        Product::forTenant($tenantA, fn (): Product => Product::query()->create([
            'sku' => 'CROSS-TENANT',
            'name' => 'Attempted product',
            'type' => ProductType::FinishedGood,
            'category_id' => $foreignCategory->id,
        ]));
    }

    public function test_database_rejects_a_product_linked_to_another_tenants_category(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignCategory = $this->createCategory($tenantB, 'Foreign category');

        $this->expectException(QueryException::class);

        DB::table('catalog_products')->insert([
            'tenant_id' => $tenantA,
            'category_id' => $foreignCategory->id,
            'sku' => 'CROSS-TENANT',
            'name' => 'Attempted product',
            'type' => ProductType::FinishedGood->value,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
