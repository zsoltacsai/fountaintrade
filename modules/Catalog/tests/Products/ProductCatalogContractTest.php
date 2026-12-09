<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use Carbon\CarbonImmutable;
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

    public function test_changed_since_walks_the_products_in_updated_order_with_a_keyset_cursor(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
        $first = $this->createProduct($tenantId, ['sku' => 'DELTA-1']);
        $second = $this->createProduct($tenantId, ['sku' => 'DELTA-2']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:05:00'));
        $third = $this->createProduct($tenantId, ['sku' => 'DELTA-3']);
        $this->travelBack();

        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductCatalog::class);

        $all = $catalog->changedSince(null);
        $this->assertSame([$first->id, $second->id, $third->id], array_map(static fn (ProductData $product): int => $product->id, $all));
        $this->assertSame('2026-12-01T10:05:00+00:00', $all[2]->updatedAt?->toIso8601String());

        $page = $catalog->changedSince(null, null, 2);
        $this->assertCount(2, $page);

        $next = $catalog->changedSince($page[1]->updatedAt, $page[1]->id, 2);
        $this->assertSame([$third->id], array_map(static fn (ProductData $product): int => $product->id, $next));

        $this->assertSame([], $catalog->changedSince($all[2]->updatedAt, $third->id));
    }

    public function test_changed_since_reports_archived_products_only_for_a_delta(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
        $kept = $this->createProduct($tenantId, ['sku' => 'KEPT-1']);
        $gone = $this->createProduct($tenantId, ['sku' => 'GONE-1']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 11:00:00'));
        $gone->delete();
        $this->travelBack();

        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductCatalog::class);

        $snapshot = $catalog->changedSince(null);
        $this->assertSame([$kept->id], array_map(static fn (ProductData $product): int => $product->id, $snapshot));

        $delta = $catalog->changedSince(CarbonImmutable::parse('2026-12-01 10:30:00'));
        $this->assertCount(1, $delta);
        $this->assertSame($gone->id, $delta[0]->id);
        $this->assertTrue($delta[0]->archived);
        $this->assertFalse($delta[0]->active);
    }

    public function test_changed_since_never_returns_another_tenants_products(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $mine = $this->createProduct($tenantId, ['sku' => 'MINE-1']);
        $this->createProduct($otherTenantId, ['sku' => 'THEIRS-1']);

        $this->actAsTenant($tenantId);
        $catalog = $this->app->make(ProductCatalog::class);

        $this->assertSame([$mine->id], array_map(static fn (ProductData $product): int => $product->id, $catalog->changedSince(null)));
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
