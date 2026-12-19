<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductListFilter;
use FountainTrade\Catalog\Contracts\ProductListing;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductListingContractTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    private ProductListing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
        $this->listing = $this->app->make(ProductListing::class);
    }

    /**
     * @param  list<ProductData>  $products
     * @return list<string>
     */
    private function skus(array $products): array
    {
        return array_map(static fn (ProductData $product): string => $product->sku, $products);
    }

    public function test_the_listing_walks_products_by_id_with_a_cursor(): void
    {
        foreach (['A', 'B', 'C', 'D', 'E'] as $sku) {
            $this->createProduct($this->tenantId, ['sku' => $sku]);
        }

        $first = $this->listing->listing(new ProductListFilter, null, 2);
        $second = $this->listing->listing(new ProductListFilter, $first[1]->id, 2);
        $third = $this->listing->listing(new ProductListFilter, $second[1]->id, 2);

        $this->assertSame(['A', 'B'], $this->skus($first));
        $this->assertSame(['C', 'D'], $this->skus($second));
        $this->assertSame(['E'], $this->skus($third));
    }

    public function test_filters_apply_in_the_database(): void
    {
        $coffee = $this->createCategory($this->tenantId, 'Coffee');
        $tea = $this->createCategory($this->tenantId, 'Tea');
        $this->createProduct($this->tenantId, ['sku' => 'ESP-1', 'name' => 'Espresso', 'category_id' => $coffee->id]);
        $this->createProduct($this->tenantId, ['sku' => 'ESP-2', 'name' => 'Espresso old', 'category_id' => $coffee->id, 'active' => false]);
        $this->createProduct($this->tenantId, ['sku' => 'TEA-1', 'name' => 'Green tea', 'category_id' => $tea->id]);

        $this->assertSame(['ESP-1', 'TEA-1'], $this->skus($this->listing->listing(new ProductListFilter)));
        $this->assertSame(['ESP-1', 'ESP-2', 'TEA-1'], $this->skus($this->listing->listing(new ProductListFilter(activeOnly: false))));
        $this->assertSame(['ESP-1'], $this->skus($this->listing->listing(new ProductListFilter(categoryIds: [$coffee->id]))));
        $this->assertSame(['TEA-1'], $this->skus($this->listing->listing(new ProductListFilter(term: 'green'))));
        $this->assertSame(2, $this->listing->countMatching(new ProductListFilter));
        $this->assertSame(1, $this->listing->countMatching(new ProductListFilter(categoryIds: [$tea->id])));
    }

    public function test_another_tenants_products_never_appear(): void
    {
        $this->createProduct($this->tenantId, ['sku' => 'MINE']);
        [$other] = $this->tenantWithMember(SystemRole::Manager);
        $this->createProduct($other, ['sku' => 'THEIRS']);

        $this->assertSame(['MINE'], $this->skus($this->listing->listing(new ProductListFilter)));
        $this->assertSame(1, $this->listing->countMatching(new ProductListFilter));
    }
}
