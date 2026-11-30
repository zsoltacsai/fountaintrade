<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Variants;

use FountainTrade\Catalog\Contracts\ProductVariantCatalog;
use FountainTrade\Catalog\Contracts\ProductVariantData;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductVariantContractTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_the_container_resolves_the_product_variant_catalog_contract(): void
    {
        $this->assertInstanceOf(ProductVariantCatalog::class, $this->app->make(ProductVariantCatalog::class));
    }

    public function test_the_contract_returns_variant_data_with_the_expected_fields(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $variant = $this->createVariant($tenantId, $product, [
            'sku' => 'CONTRACT-VAR',
            'name' => 'Contract variant',
            'size' => 'L',
            'color' => 'Red',
            'active' => false,
        ]);

        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductVariantCatalog::class);

        $byId = $catalog->find($variant->id);
        $bySku = $catalog->findBySku('CONTRACT-VAR');

        $this->assertInstanceOf(ProductVariantData::class, $byId);
        $this->assertInstanceOf(ProductVariantData::class, $bySku);
        $this->assertSame($byId->id, $bySku->id);
        $this->assertSame($tenantId, $byId->tenantId);
        $this->assertSame($product->id, $byId->productId);
        $this->assertSame('CONTRACT-VAR', $byId->sku);
        $this->assertSame('Contract variant', $byId->name);
        $this->assertSame('L', $byId->size);
        $this->assertSame('Red', $byId->color);
        $this->assertFalse($byId->active);
    }

    public function test_the_contract_lists_the_variants_of_a_product_in_id_order(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $first = $this->createVariant($tenantId, $product, ['name' => 'First']);
        $second = $this->createVariant($tenantId, $product, ['name' => 'Second']);
        $this->createVariant($tenantId, $this->createProduct($tenantId), ['name' => 'Other product']);

        $this->actAsTenant($tenantId);
        $variants = $this->app->make(ProductVariantCatalog::class)->forProduct($product->id);

        $this->assertCount(2, $variants);
        $this->assertSame([$first->id, $second->id], array_map(static fn (ProductVariantData $variant): int => $variant->id, $variants));
    }

    public function test_an_unknown_variant_returns_null_and_an_empty_list(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductVariantCatalog::class);

        $this->assertNull($catalog->find(999999));
        $this->assertNull($catalog->findBySku('MISSING-VAR'));
        $this->assertSame([], $catalog->forProduct(999999));
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $this->expectException(MissingTenantContext::class);

        $this->app->make(ProductVariantCatalog::class)->forProduct(1);
    }

    public function test_variant_sku_is_available_through_the_contract(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $variant = $this->createVariant($tenantId, $product, ['sku' => 'LOOKUP-VAR']);

        $this->actAsTenant($tenantId);

        $this->assertSame($variant->id, $this->app->make(ProductVariantCatalog::class)->findBySku('LOOKUP-VAR')?->id);
    }
}
