<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Variants;

use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Models\ProductVariant;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductVariantManagementTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);

        $this->get(route('catalog.products.variants.index', ['product' => $product->id]))
            ->assertRedirect(route('login'));
    }

    public function test_a_manager_sees_only_the_variants_of_the_selected_product(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['name' => 'Coffee beans']);
        $otherProduct = $this->createProduct($tenantId, ['name' => 'Tea']);
        $this->createVariant($tenantId, $product, ['name' => 'Large', 'size' => 'L']);
        $this->createVariant($tenantId, $product, ['name' => 'Small', 'size' => 'S']);
        $this->createVariant($tenantId, $otherProduct, ['name' => 'Tea variant']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('catalog.products.variants.index', ['product' => $product->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('catalog/ProductVariants')
                ->where('product.name', 'Coffee beans')
                ->where('product.variants_count', 2)
                ->has('variants', 2)
                ->where('variants.0.name', 'Large')
                ->where('canManage', true));
    }

    public function test_a_manager_creates_a_variant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $payload = $this->payload(['name' => 'Large / Red']);

        $this->actingAs($manager)
            ->post(route('catalog.products.variants.store', ['product' => $product->id]), $payload)
            ->assertRedirect(route('catalog.products.variants.index', ['product' => $product->id]))
            ->assertSessionHasNoErrors();

        $variant = ProductVariant::query()->where('sku', $payload['sku'])->firstOrFail();

        $this->assertSame($tenantId, $variant->tenant_id);
        $this->assertSame($product->id, $variant->product_id);
        $this->assertSame('Large / Red', $variant->name);
        $this->assertSame('L', $variant->size);
        $this->assertSame('Red', $variant->color);
        $this->assertTrue($variant->active);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'catalog.product_variant.created',
            'tenant_id' => $tenantId,
            'subject_type' => 'catalog_product_variant',
            'subject_id' => $variant->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_variant_sku_must_be_unique_within_the_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->createVariant($tenantId, $product, ['sku' => 'DUP-1']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.variants.store', ['product' => $product->id]), $this->payload(['sku' => 'DUP-1']))
            ->assertSessionHasErrors('sku');

        $this->assertSame(1, ProductVariant::query()->where('sku', 'DUP-1')->count());
    }

    public function test_a_variant_sku_is_unique_across_products_within_the_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $first = $this->createProduct($tenantId);
        $second = $this->createProduct($tenantId);
        $this->createVariant($tenantId, $first, ['sku' => 'SHARED-VARIANT']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.variants.store', ['product' => $second->id]), $this->payload(['sku' => 'SHARED-VARIANT']))
            ->assertSessionHasErrors('sku');
    }

    public function test_the_same_variant_sku_can_exist_in_two_tenants(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $productA = $this->createProduct($tenantA);
        $productB = $this->createProduct($tenantB);

        $this->createVariant($tenantA, $productA, ['sku' => 'SHARED-1']);
        $this->createVariant($tenantB, $productB, ['sku' => 'SHARED-1']);

        $this->assertSame(2, ProductVariant::withoutTenantScope()->where('sku', 'SHARED-1')->count());
    }

    public function test_a_manager_updates_a_variant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $variant = $this->createVariant($tenantId, $product, ['sku' => 'OLD-1', 'name' => 'Old']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('catalog.products.variants.update', ['product' => $product->id, 'variant' => $variant->id]), $this->payload([
                'sku' => 'NEW-1',
                'name' => 'New',
                'size' => 'XL',
                'color' => 'Blue',
                'active' => false,
            ]))
            ->assertRedirect(route('catalog.products.variants.index', ['product' => $product->id]))
            ->assertSessionHasNoErrors();

        $variant->refresh();

        $this->assertSame('NEW-1', $variant->sku);
        $this->assertSame('New', $variant->name);
        $this->assertSame('XL', $variant->size);
        $this->assertSame('Blue', $variant->color);
        $this->assertFalse($variant->active);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'catalog.product_variant.updated',
            'tenant_id' => $tenantId,
            'subject_id' => $variant->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_variant_can_keep_its_own_sku_during_an_update(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $variant = $this->createVariant($tenantId, $product, ['sku' => 'KEEP-1']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('catalog.products.variants.update', ['product' => $product->id, 'variant' => $variant->id]), $this->payload([
                'sku' => 'KEEP-1',
                'name' => 'Renamed',
            ]))
            ->assertRedirect(route('catalog.products.variants.index', ['product' => $product->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed', $variant->refresh()->name);
    }

    public function test_a_manager_deletes_a_variant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $variant = $this->createVariant($tenantId, $product);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->delete(route('catalog.products.variants.destroy', ['product' => $product->id, 'variant' => $variant->id]))
            ->assertRedirect(route('catalog.products.variants.index', ['product' => $product->id]));

        $this->assertNull(ProductVariant::withoutTenantScope()->find($variant->id));
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'catalog.product_variant.deleted',
            'tenant_id' => $tenantId,
            'subject_id' => $variant->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_deleting_a_product_deletes_its_variants_with_events_and_audit(): void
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

    public function test_updating_a_variant_to_an_existing_sku_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $first = $this->createVariant($tenantId, $product, ['sku' => 'FIRST']);
        $second = $this->createVariant($tenantId, $product, ['sku' => 'SECOND']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('catalog.products.variants.update', ['product' => $product->id, 'variant' => $second->id]), $this->payload([
                'sku' => $first->sku,
            ]))
            ->assertSessionHasErrors('sku');

        $this->assertSame('SECOND', $second->refresh()->sku);
    }

    public function test_a_variant_cannot_be_changed_through_another_product(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $first = $this->createProduct($tenantId);
        $second = $this->createProduct($tenantId);
        $variant = $this->createVariant($tenantId, $second, ['name' => 'Second product variant']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('catalog.products.variants.update', ['product' => $first->id, 'variant' => $variant->id]), $this->payload(['name' => 'Hijacked']))
            ->assertNotFound();

        $this->actingAs($manager)
            ->delete(route('catalog.products.variants.destroy', ['product' => $first->id, 'variant' => $variant->id]))
            ->assertNotFound();

        $this->assertSame('Second product variant', $variant->refresh()->name);
    }

    public function test_the_product_list_exposes_the_variant_count(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['name' => 'Coffee beans']);
        $this->createVariant($tenantId, $product);
        $this->createVariant($tenantId, $product);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('catalog.products.index'))
            ->assertOk()
            ->assertJsonPath('products.0.variants_count', 2);
    }

    public function test_a_cashier_cannot_view_or_manage_variants(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)
            ->getJson(route('catalog.products.variants.index', ['product' => $product->id]))
            ->assertForbidden();

        $this->actingAs($cashier)
            ->postJson(route('catalog.products.variants.store', ['product' => $product->id]), $this->payload())
            ->assertForbidden();
    }

    public function test_an_accountant_cannot_view_or_manage_variants(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)
            ->getJson(route('catalog.products.variants.index', ['product' => $product->id]))
            ->assertForbidden();

        $this->actingAs($accountant)
            ->postJson(route('catalog.products.variants.store', ['product' => $product->id]), $this->payload())
            ->assertForbidden();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidVariants(): iterable
    {
        yield 'missing sku' => [['sku' => ''], 'sku'];
        yield 'sku too long' => [['sku' => str_repeat('a', 65)], 'sku'];
        yield 'missing name' => [['name' => ''], 'name'];
        yield 'name too long' => [['name' => str_repeat('a', 121)], 'name'];
        yield 'size too long' => [['size' => str_repeat('a', 65)], 'size'];
        yield 'color too long' => [['color' => str_repeat('a', 65)], 'color'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidVariants')]
    public function test_invalid_variant_input_is_rejected(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.variants.store', ['product' => $product->id]), array_replace($this->payload(), $overrides))
            ->assertSessionHasErrors($field);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'sku' => 'VAR-'.bin2hex(random_bytes(4)),
            'name' => 'Large / Red',
            'size' => 'L',
            'color' => 'Red',
            'active' => true,
        ], $overrides);
    }
}
