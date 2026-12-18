<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Categories;

use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCategoryData;
use FountainTrade\Catalog\Contracts\ProductCategoryPaths;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ProductCategoryPathsTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    private ProductCategoryPaths $paths;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
        $this->paths = $this->app->make(ProductCategoryPaths::class);
    }

    public function test_the_path_of_a_categorised_product_is_its_category(): void
    {
        $category = $this->createCategory($this->tenantId, 'Coffee');
        $product = $this->createProduct($this->tenantId, ['category_id' => $category->id]);

        $path = $this->paths->forProduct($product->id);

        $this->assertEquals([new ProductCategoryData($category->id, 'Coffee')], $path);
        $this->assertEquals($path, $this->paths->forProduct((string) $product->id));
    }

    public function test_a_product_without_a_category_has_an_empty_path_and_a_missing_one_has_null(): void
    {
        $product = $this->createProduct($this->tenantId);

        $this->assertSame([], $this->paths->forProduct($product->id));
        $this->assertNull($this->paths->forProduct(999999));
        $this->assertNull($this->paths->forProduct('abc'));
        $this->assertSame([], $this->paths->forProducts([]));
        $this->assertSame([], $this->paths->forProducts(['abc', '', -3]));
    }

    public function test_an_archived_product_has_no_path(): void
    {
        $category = $this->createCategory($this->tenantId);
        $product = $this->createProduct($this->tenantId, ['category_id' => $category->id]);

        Product::forTenant($this->tenantId, static fn (): ?bool => $product->delete());

        $this->assertNull($this->paths->forProduct($product->id));
        $this->assertSame([], $this->paths->forProducts([$product->id]));
    }

    public function test_an_archived_category_gives_an_empty_path(): void
    {
        $category = $this->createCategory($this->tenantId);
        $product = $this->createProduct($this->tenantId, ['category_id' => $category->id]);

        ProductCategory::forTenant($this->tenantId, static fn (): ?bool => $category->delete());

        $this->assertSame([], $this->paths->forProduct($product->id));
    }

    public function test_many_products_are_resolved_with_a_constant_number_of_queries(): void
    {
        $first = $this->createCategory($this->tenantId, 'Tea');
        $second = $this->createCategory($this->tenantId, 'Cake');

        $build = function (int $count) use ($first, $second): array {
            $ids = [];

            for ($index = 0; $index < $count; $index++) {
                $ids[] = $this->createProduct($this->tenantId, ['category_id' => $index % 3 === 0 ? null : ($index % 3 === 1 ? $first->id : $second->id)])->id;
            }

            return $ids;
        };

        $few = $build(3);
        $many = [...$few, ...$build(24)];
        $this->paths->forProducts([]);

        DB::enableQueryLog();
        $paths = $this->paths->forProducts($few);
        $fewQueries = count(DB::getQueryLog());
        DB::flushQueryLog();

        $manyPaths = $this->paths->forProducts($many);
        $manyQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(3, $paths);
        $this->assertCount(27, $manyPaths);
        $this->assertSame($fewQueries, $manyQueries);
        $this->assertSame([], $manyPaths[$few[0]]);
        $this->assertSame('Tea', $manyPaths[$few[1]][0]->name);
        $this->assertSame('Cake', $manyPaths[$few[2]][0]->name);
    }

    public function test_another_tenants_products_and_categories_are_invisible(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $foreignCategory = $this->createCategory($otherTenantId, 'Foreign');
        $foreign = $this->createProduct($otherTenantId, ['category_id' => $foreignCategory->id]);
        $own = $this->createProduct($this->tenantId);

        $this->assertNull($this->paths->forProduct($foreign->id));
        $this->assertSame([$own->id => []], $this->paths->forProducts([$foreign->id, $own->id]));

        $this->actAsTenant($otherTenantId);
        $this->assertEquals([new ProductCategoryData($foreignCategory->id, 'Foreign')], $this->paths->forProduct($foreign->id));
        $this->assertNull($this->paths->forProduct($own->id));
    }

    public function test_archived_products_are_excluded_explicitly_while_live_ones_in_the_same_call_resolve(): void
    {
        $category = $this->createCategory($this->tenantId, 'Tea');
        $live = $this->createProduct($this->tenantId, ['category_id' => $category->id]);
        $archived = $this->createProduct($this->tenantId, ['category_id' => $category->id]);

        Product::forTenant($this->tenantId, static fn (): ?bool => $archived->delete());

        $paths = $this->paths->forProducts([$live->id, $archived->id]);

        $this->assertSame([$live->id], array_keys($paths));
        $this->assertSame('Tea', $paths[$live->id][0]->name);
        $this->assertNull($this->paths->forProduct($archived->id));
    }

    public function test_the_category_model_is_flat_so_every_path_has_at_most_one_level(): void
    {
        $this->assertFalse(Schema::hasColumn('catalog_categories', 'parent_id'));

        $category = $this->createCategory($this->tenantId, 'Only level');
        $product = $this->createProduct($this->tenantId, ['category_id' => $category->id]);

        $this->assertCount(1, $this->paths->forProduct($product->id) ?? []);
    }

    public function test_the_contract_needs_a_tenant_context_and_the_catalog_module(): void
    {
        $product = $this->createProduct($this->tenantId);

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'catalog');

        try {
            $this->paths->forProduct($product->id);
            $this->fail('The contract served a tenant without the catalog module.');
        } catch (CatalogUnavailable) {
            $this->addToAssertionCount(1);
        }

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);
        $this->paths->forProduct($product->id);
    }
}
