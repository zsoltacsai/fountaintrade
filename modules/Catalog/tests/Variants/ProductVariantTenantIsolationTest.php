<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Variants;

use FountainTrade\Catalog\Contracts\ProductVariantCatalog;
use FountainTrade\Catalog\Models\ProductVariant;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Catalog\Tests\Fixtures\ProductVariantCountJob;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProductVariantTenantIsolationTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_tenant_a_cannot_see_the_variants_of_a_foreign_product(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignProduct = $this->createProduct($tenantB);
        $this->createVariant($tenantB, $foreignProduct, ['name' => 'Foreign variant']);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->get(route('catalog.products.variants.index', ['product' => $foreignProduct->id]))
            ->assertNotFound();
    }

    public function test_tenant_a_cannot_update_or_delete_a_foreign_variant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignProduct = $this->createProduct($tenantB);
        $foreignVariant = $this->createVariant($tenantB, $foreignProduct, ['name' => 'Foreign variant']);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->putJson(route('catalog.products.variants.update', ['product' => $foreignProduct->id, 'variant' => $foreignVariant->id]), [
                'sku' => 'HIJACKED',
                'name' => 'Hijacked',
            ])
            ->assertNotFound();

        $this->actingAs($managerA)
            ->deleteJson(route('catalog.products.variants.destroy', ['product' => $foreignProduct->id, 'variant' => $foreignVariant->id]))
            ->assertNotFound();

        $unchanged = ProductVariant::forTenant($tenantB, fn (): ProductVariant => ProductVariant::query()->findOrFail($foreignVariant->id));

        $this->assertSame('Foreign variant', $unchanged->name);
    }

    public function test_a_foreign_variant_cannot_be_used_under_an_own_product_route(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $ownProduct = $this->createProduct($tenantA);
        $foreignProduct = $this->createProduct($tenantB);
        $foreignVariant = $this->createVariant($tenantB, $foreignProduct, ['name' => 'Foreign variant']);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->putJson(route('catalog.products.variants.update', ['product' => $ownProduct->id, 'variant' => $foreignVariant->id]), [
                'sku' => 'HIJACKED',
                'name' => 'Hijacked',
            ])
            ->assertNotFound();

        $this->actingAs($managerA)
            ->deleteJson(route('catalog.products.variants.destroy', ['product' => $ownProduct->id, 'variant' => $foreignVariant->id]))
            ->assertNotFound();

        $unchanged = ProductVariant::forTenant($tenantB, fn (): ProductVariant => ProductVariant::query()->findOrFail($foreignVariant->id));

        $this->assertSame('Foreign variant', $unchanged->name);
    }

    public function test_the_variant_contract_is_scoped_to_the_current_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $productA = $this->createProduct($tenantA);
        $productB = $this->createProduct($tenantB);
        $variantA = $this->createVariant($tenantA, $productA, ['sku' => 'ALPHA-VAR']);
        $variantB = $this->createVariant($tenantB, $productB, ['sku' => 'BETA-VAR']);

        $this->actAsTenant($tenantA);
        $catalog = $this->app->make(ProductVariantCatalog::class);

        $this->assertNotNull($catalog->find($variantA->id));
        $this->assertNotNull($catalog->findBySku('ALPHA-VAR'));
        $this->assertNull($catalog->find($variantB->id));
        $this->assertNull($catalog->findBySku('BETA-VAR'));
        $this->assertSame([], $catalog->forProduct($productB->id));
        $this->assertCount(1, $catalog->forProduct($productA->id));
    }

    public function test_a_queued_job_sees_only_the_variants_of_its_tenant(): void
    {
        config(['queue.default' => 'sync']);

        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $productA = $this->createProduct($tenantA);
        $productB = $this->createProduct($tenantB);
        $this->createVariant($tenantA, $productA);
        $this->createVariant($tenantA, $productA);
        $this->createVariant($tenantB, $productB);

        ProductVariantCountJob::reset();

        $this->app->make(ManagesTenantContext::class)->runAs($tenantA, static function (): void {
            ProductVariantCountJob::dispatch();
        });

        $this->assertSame([2], ProductVariantCountJob::$counts);
    }

    public function test_database_rejects_a_variant_linked_to_another_tenants_product(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignProduct = $this->createProduct($tenantB);

        $this->expectException(QueryException::class);

        DB::table('catalog_product_variants')->insert([
            'tenant_id' => $tenantA,
            'product_id' => $foreignProduct->id,
            'sku' => 'CROSS-TENANT',
            'name' => 'Attempted variant',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
