<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductCatalogContractTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_the_container_resolves_the_product_catalog_contract(): void
    {
        $this->assertInstanceOf(ProductCatalog::class, $this->app->make(ProductCatalog::class));
    }

    public function test_the_contract_returns_product_data_with_the_expected_fields(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, [
            'sku' => 'CONTRACT-1',
            'name' => 'Contract product',
            'type' => ProductType::SemiFinished,
            'description' => 'Made in house',
            'active' => false,
        ]);

        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductCatalog::class);

        $byId = $catalog->find($product->id);
        $bySku = $catalog->findBySku('CONTRACT-1');

        $this->assertInstanceOf(ProductData::class, $byId);
        $this->assertInstanceOf(ProductData::class, $bySku);
        $this->assertSame($byId->id, $bySku->id);
        $this->assertSame($tenantId, $byId->tenantId);
        $this->assertSame('CONTRACT-1', $byId->sku);
        $this->assertSame('Contract product', $byId->name);
        $this->assertSame(ProductType::SemiFinished, $byId->type);
        $this->assertSame('Made in house', $byId->description);
        $this->assertFalse($byId->active);
    }

    public function test_an_unknown_product_returns_null(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductCatalog::class);

        $this->assertNull($catalog->find(999999));
        $this->assertNull($catalog->findBySku('MISSING-1'));
    }

    public function test_product_types_have_translated_labels(): void
    {
        app()->setLocale('en');

        $this->assertSame('Raw material', ProductType::RawMaterial->label());
        $this->assertSame('Semi-finished product', ProductType::SemiFinished->label());
        $this->assertSame('Finished product', ProductType::FinishedGood->label());

        app()->setLocale('hu');

        $this->assertSame('Alapanyag', ProductType::RawMaterial->label());
        $this->assertSame('Félkész termék', ProductType::SemiFinished->label());
        $this->assertSame('Késztermék', ProductType::FinishedGood->label());
    }
}
