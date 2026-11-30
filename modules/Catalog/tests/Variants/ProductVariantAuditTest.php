<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Variants;

use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductVariant;
use FountainTrade\Catalog\Services\ProductDeletion;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

final class ProductVariantAuditTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_creating_updating_and_deleting_a_variant_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.variants.store', ['product' => $product->id]), $this->payload('AUDIT-VAR'))
            ->assertRedirect(route('catalog.products.variants.index', ['product' => $product->id]));

        $variant = ProductVariant::query()->where('sku', 'AUDIT-VAR')->firstOrFail();

        $created = $this->auditRow('catalog.product_variant.created');

        $this->assertSame($tenantId, $created['tenant_id']);
        $this->assertSame($manager->id, $created['actor_id']);
        $this->assertSame('catalog_product_variant', $created['subject_type']);
        $this->assertSame((string) $variant->id, $created['subject_id']);

        $this->actingAs($manager)
            ->put(route('catalog.products.variants.update', ['product' => $product->id, 'variant' => $variant->id]), $this->payload('AUDIT-VAR', [
                'name' => 'Audited rename',
                'size' => 'XL',
                'color' => 'Blue',
                'active' => false,
            ]))
            ->assertRedirect(route('catalog.products.variants.index', ['product' => $product->id]));

        $updatedContext = $this->auditContext('catalog.product_variant.updated');

        $this->assertSame('Audited rename', $updatedContext['name'] ?? null);
        $this->assertSame('XL', $updatedContext['size'] ?? null);
        $this->assertSame('Blue', $updatedContext['color'] ?? null);
        $this->assertFalse($updatedContext['active'] ?? null);

        $this->actingAs($manager)
            ->delete(route('catalog.products.variants.destroy', ['product' => $product->id, 'variant' => $variant->id]))
            ->assertRedirect(route('catalog.products.variants.index', ['product' => $product->id]));

        $deleted = $this->auditRow('catalog.product_variant.deleted');

        $this->assertSame($tenantId, $deleted['tenant_id']);
        $this->assertSame($manager->id, $deleted['actor_id']);
        $this->assertSame('catalog_product_variant', $deleted['subject_type']);
        $this->assertSame((string) $variant->id, $deleted['subject_id']);
    }

    public function test_a_failed_product_deletion_rolls_back_without_events_or_audit(): void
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

        Product::deleting(static function (): void {
            throw new RuntimeException('product deletion failed');
        });

        try {
            app(ProductDeletion::class)->delete($product, $manager->id);
            $this->fail('The product deletion should have failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('product deletion failed', $exception->getMessage());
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

    /**
     * @return array<string, mixed>
     */
    private function auditRow(string $action): array
    {
        $row = DB::table('core_audit_logs')->where('action', $action)->latest('id')->first();

        $this->assertNotNull($row, "Missing audit entry [{$action}].");

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditContext(string $action): array
    {
        $context = json_decode((string) ($this->auditRow($action)['context'] ?? ''), true, 16, JSON_THROW_ON_ERROR);

        $this->assertIsArray($context);

        /** @var array<string, mixed> $context */
        return $context;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(string $sku, array $overrides = []): array
    {
        return array_replace([
            'sku' => $sku,
            'name' => 'Audit variant',
            'size' => 'L',
            'color' => 'Red',
            'active' => true,
        ], $overrides);
    }
}
