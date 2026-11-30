<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Variants;

use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Models\ProductVariant;
use FountainTrade\Catalog\Services\ProductDeletion;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

final class ProductDeletionEventTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithCatalogTenants;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_deleting_a_product_emits_events_and_audits_each_variant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $first = $this->createVariant($tenantId, $product, ['name' => 'First']);
        $second = $this->createVariant($tenantId, $product, ['name' => 'Second']);
        $this->actAsTenant($tenantId);

        $deletedProductIds = [];
        $deletedVariantIds = [];
        $emissionOrder = [];

        Event::listen(ProductDeleted::class, static function (ProductDeleted $event) use (&$deletedProductIds, &$emissionOrder): void {
            $deletedProductIds[] = $event->productId;
            $emissionOrder[] = 'product';
        });
        Event::listen(ProductVariantDeleted::class, static function (ProductVariantDeleted $event) use (&$deletedVariantIds, &$emissionOrder): void {
            $deletedVariantIds[] = $event->variantId;
            $emissionOrder[] = 'variant:'.$event->variantId;
        });

        $this->actingAs($manager)
            ->delete(route('catalog.products.destroy', ['product' => $product->id]))
            ->assertRedirect(route('catalog.products.index'));

        $this->assertSame([$product->id], $deletedProductIds);
        $this->assertSame([$first->id, $second->id], $deletedVariantIds);
        $this->assertSame(['variant:'.$first->id, 'variant:'.$second->id, 'product'], $emissionOrder);
        $this->assertNull(ProductVariant::withoutTenantScope()->find($first->id));
        $this->assertNull(ProductVariant::withoutTenantScope()->find($second->id));

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'catalog.product.deleted',
            'tenant_id' => $tenantId,
            'subject_id' => $product->id,
            'actor_id' => $manager->id,
        ]);

        foreach ([$first, $second] as $variant) {
            $this->assertDatabaseHas('core_audit_logs', [
                'action' => 'catalog.product_variant.deleted',
                'tenant_id' => $tenantId,
                'subject_type' => 'catalog_product_variant',
                'subject_id' => $variant->id,
                'actor_id' => $manager->id,
            ]);
        }
    }

    public function test_an_outer_transaction_rollback_discards_product_and_variant_events(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $first = $this->createVariant($tenantId, $product, ['name' => 'First']);
        $second = $this->createVariant($tenantId, $product, ['name' => 'Second']);
        $this->actAsTenant($tenantId);

        $deletedProductIds = [];
        $deletedVariantIds = [];

        Event::listen(ProductDeleted::class, static function (ProductDeleted $event) use (&$deletedProductIds): void {
            $deletedProductIds[] = $event->productId;
        });
        Event::listen(ProductVariantDeleted::class, static function (ProductVariantDeleted $event) use (&$deletedVariantIds): void {
            $deletedVariantIds[] = $event->variantId;
        });

        try {
            DB::transaction(function () use ($product, $manager): void {
                app(ProductDeletion::class)->delete($product, $manager->id);

                throw new RuntimeException('outer transaction rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('outer transaction rollback', $exception->getMessage());
        }

        $this->assertSame([], $deletedProductIds);
        $this->assertSame([], $deletedVariantIds);
        $this->assertSame(0, DB::table('core_audit_logs')->whereIn('action', [
            'catalog.product.deleted',
            'catalog.product_variant.deleted',
        ])->count());

        $this->assertDatabaseHas('catalog_products', [
            'id' => $product->id,
            'tenant_id' => $tenantId,
        ]);

        foreach ([$first, $second] as $variant) {
            $this->assertDatabaseHas('catalog_product_variants', [
                'id' => $variant->id,
                'tenant_id' => $tenantId,
                'product_id' => $product->id,
            ]);
        }
    }
}
