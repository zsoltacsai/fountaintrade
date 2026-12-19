<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Categories;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCategoryPaths;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductCategoryTreeTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    private function child(string $name, ProductCategory $parent): ProductCategory
    {
        return ProductCategory::forTenant($this->tenantId, static fn (): ProductCategory => ProductCategory::query()->create(['name' => $name, 'parent_category_id' => $parent->id]));
    }

    public function test_the_path_of_a_product_runs_from_the_root_to_its_category(): void
    {
        $home = $this->createCategory($this->tenantId, 'Home');
        $furniture = $this->child('Furniture', $home);
        $chairs = $this->child('Chairs', $furniture);
        $product = $this->createProduct($this->tenantId, ['category_id' => $chairs->id]);

        $path = $this->app->make(ProductCategoryPaths::class)->forProduct($product->id);

        $this->assertSame(['Home', 'Furniture', 'Chairs'], array_map(static fn ($category): string => $category->name, $path ?? []));
        $this->assertSame([$home->id, $furniture->id, $chairs->id], array_map(static fn ($category): int => $category->id, $path ?? []));
    }

    public function test_an_archived_ancestor_stays_in_the_path_but_an_archived_category_empties_it(): void
    {
        $home = $this->createCategory($this->tenantId, 'Home');
        $chairs = $this->child('Chairs', $home);
        $product = $this->createProduct($this->tenantId, ['category_id' => $chairs->id]);
        $paths = $this->app->make(ProductCategoryPaths::class);

        $home->delete();
        $this->assertCount(2, $paths->forProduct($product->id) ?? []);

        $chairs->delete();
        $this->assertSame([], $paths->forProduct($product->id));
    }

    public function test_a_manager_creates_a_subcategory_and_the_list_is_in_tree_order(): void
    {
        $home = $this->createCategory($this->tenantId, 'Home');
        $this->createCategory($this->tenantId, 'Garden');

        $this->actingAs($this->manager)
            ->post(route('catalog.categories.store'), ['name' => 'Furniture', 'parent_category_id' => $home->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->manager)
            ->get(route('catalog.categories.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('categories.0.name', 'Garden')
                ->where('categories.1.name', 'Home')
                ->where('categories.2.name', 'Furniture')
                ->where('categories.2.path', 'Home › Furniture')
                ->where('categories.2.depth', 2)
                ->where('categories.2.parent_category_id', $home->id));
    }

    public function test_a_category_cannot_be_moved_under_itself_or_its_descendant(): void
    {
        $home = $this->createCategory($this->tenantId, 'Home');
        $furniture = $this->child('Furniture', $home);

        foreach ([$home->id, $furniture->id] as $target) {
            $this->actingAs($this->manager)
                ->putJson(route('catalog.categories.update', ['category' => $home->id]), ['name' => 'Home', 'parent_category_id' => $target])
                ->assertJsonValidationErrors('parent_category_id');
        }

        $this->assertNull($home->refresh()->parent_category_id);
    }

    public function test_the_nesting_depth_is_limited(): void
    {
        $level = $this->createCategory($this->tenantId, 'L1');

        foreach (['L2', 'L3', 'L4'] as $name) {
            $level = $this->child($name, $level);
        }

        $this->actingAs($this->manager)
            ->postJson(route('catalog.categories.store'), ['name' => 'L5', 'parent_category_id' => $level->id])
            ->assertJsonValidationErrors('parent_category_id');
    }

    public function test_moving_a_branch_must_keep_the_whole_subtree_within_the_limit(): void
    {
        $root = $this->createCategory($this->tenantId, 'Root');
        $a = $this->child('A', $root);
        $b = $this->child('B', $a);
        $c = $this->child('C', $b);
        $other = $this->createCategory($this->tenantId, 'Other');
        $deep = $this->child('Deep', $this->child('Deeper', $other));

        $this->actingAs($this->manager)
            ->putJson(route('catalog.categories.update', ['category' => $a->id]), ['name' => 'A', 'parent_category_id' => $deep->id])
            ->assertJsonValidationErrors('parent_category_id');

        $this->actingAs($this->manager)
            ->putJson(route('catalog.categories.update', ['category' => $c->id]), ['name' => 'C', 'parent_category_id' => null])
            ->assertOk();

        $this->assertNull($c->refresh()->parent_category_id);
    }

    public function test_an_update_without_a_parent_keeps_the_existing_parent(): void
    {
        $home = $this->createCategory($this->tenantId, 'Home');
        $furniture = $this->child('Furniture', $home);

        $this->actingAs($this->manager)
            ->putJson(route('catalog.categories.update', ['category' => $furniture->id]), ['name' => 'Furnishing'])
            ->assertOk();

        $this->assertSame($home->id, $furniture->refresh()->parent_category_id);
    }

    public function test_a_parent_from_another_tenant_or_an_archived_one_is_rejected(): void
    {
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->createCategory($otherTenant, 'Foreign');
        $archived = $this->createCategory($this->tenantId, 'Gone');
        $archived->delete();

        foreach ([$foreign->id, $archived->id, 999999] as $parent) {
            $this->actingAs($this->manager)
                ->postJson(route('catalog.categories.store'), ['name' => 'Child '.$parent, 'parent_category_id' => $parent])
                ->assertJsonValidationErrors('parent_category_id');
        }
    }
}
