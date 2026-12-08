<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Categories;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductCategoryManagementTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_a_manager_sees_only_categories_in_the_current_tenant(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $categoryA = $this->createCategory($tenantA, 'Coffee');
        $this->createCategory($tenantB, 'Tea');
        $this->createProduct($tenantA, ['category_id' => $categoryA->id]);
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->get(route('catalog.categories.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('catalog/Categories')
                ->has('categories', 1)
                ->where('categories.0.name', 'Coffee')
                ->where('categories.0.products_count', 1)
                ->where('canManage', true));
    }

    public function test_a_manager_creates_and_updates_a_category(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.categories.store'), ['name' => '  Coffee  '])
            ->assertRedirect(route('catalog.categories.index'))
            ->assertSessionHasNoErrors();

        $category = ProductCategory::query()->firstOrFail();
        $this->assertSame($tenantId, $category->tenant_id);
        $this->assertSame('Coffee', $category->name);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'catalog.category.created',
            'tenant_id' => $tenantId,
            'subject_id' => $category->id,
            'actor_id' => $manager->id,
        ]);

        $this->actingAs($manager)
            ->put(route('catalog.categories.update', ['category' => $category->id]), ['name' => 'Tea'])
            ->assertRedirect(route('catalog.categories.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Tea', $category->refresh()->name);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'catalog.category.updated',
            'tenant_id' => $tenantId,
            'subject_id' => $category->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_category_name_must_be_unique_within_its_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCategory($tenantId, 'Coffee');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.categories.store'), ['name' => 'Coffee'])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, ProductCategory::query()->count());
    }

    public function test_a_product_can_be_assigned_to_a_category(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $category = $this->createCategory($tenantId, 'Coffee');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.store'), [
                'sku' => 'CATEGORY-1',
                'name' => 'Coffee beans',
                'type' => ProductType::FinishedGood->value,
                'category_id' => $category->id,
            ])
            ->assertRedirect(route('catalog.products.index'))
            ->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', 'CATEGORY-1')->firstOrFail();

        $this->assertSame($category->id, $product->category_id);
    }

    public function test_the_same_category_name_can_exist_in_two_tenants(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);

        $this->createCategory($tenantA, 'Coffee');
        $this->createCategory($tenantB, 'Coffee');

        $this->assertSame(2, ProductCategory::withoutTenantScope()->where('name', 'Coffee')->count());
    }

    public function test_a_category_can_be_archived_and_its_products_keep_the_reference(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $category = $this->createCategory($tenantId);
        $product = $this->createProduct($tenantId, ['category_id' => $category->id]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->delete(route('catalog.categories.destroy', ['category' => $category->id]))
            ->assertRedirect(route('catalog.categories.index'));

        $this->assertNull(ProductCategory::query()->find($category->id));
        $this->assertNotNull(ProductCategory::query()->onlyTrashed()->find($category->id));
        $this->assertSame($category->id, $product->refresh()->category_id);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'catalog.category.archived',
            'subject_id' => $category->id,
        ]);
    }

    public function test_a_cashier_cannot_manage_categories(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)
            ->getJson(route('catalog.categories.index'))
            ->assertForbidden();

        $this->actingAs($cashier)
            ->postJson(route('catalog.categories.store'), ['name' => 'Coffee'])
            ->assertForbidden();
    }

    public function test_an_archived_category_is_not_assignable_but_stays_on_the_products_that_use_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $category = $this->createCategory($tenantId);
        $product = $this->createProduct($tenantId, ['sku' => 'CAT-1', 'category_id' => $category->id]);
        $fresh = $this->createProduct($tenantId, ['sku' => 'CAT-2']);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('catalog.categories.destroy', ['category' => $category->id]))->assertOk();

        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $fresh->id]), ['sku' => 'CAT-2', 'name' => 'Other', 'type' => ProductType::FinishedGood->value, 'category_id' => $category->id])
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), ['sku' => 'CAT-1', 'name' => 'Renamed', 'type' => ProductType::FinishedGood->value, 'category_id' => $category->id])
            ->assertOk()->assertJsonPath('product.category_archived', true);
        $this->actingAs($manager)->getJson(route('catalog.categories.index'))->assertJsonCount(0, 'categories');
        $this->actingAs($manager)->getJson(route('catalog.categories.index', ['archived' => 1]))->assertJsonCount(1, 'categories');

        $this->actingAs($manager)->postJson(route('catalog.categories.restore', ['category' => $category->id]))->assertOk();
        $this->actingAs($manager)->getJson(route('catalog.categories.index'))->assertJsonCount(1, 'categories');
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.category.restored', 'subject_id' => $category->id]);
    }
}
