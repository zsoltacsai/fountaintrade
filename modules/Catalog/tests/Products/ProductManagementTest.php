<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductManagementTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('catalog.products.index'))->assertRedirect(route('login'));
    }

    public function test_a_manager_sees_only_the_products_of_the_current_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createProduct($tenantId, ['name' => 'Espresso beans', 'type' => ProductType::RawMaterial]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('catalog.products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('catalog/Products')
                ->has('products', 1)
                ->where('products.0.name', 'Espresso beans')
                ->where('products.0.type', ProductType::RawMaterial->value)
                ->where('canManage', true)
                ->has('types', 3));
    }

    public function test_a_manager_creates_a_product_in_the_current_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $payload = $this->payload(['name' => 'Coffee beans']);

        $this->actingAs($manager)
            ->post(route('catalog.products.store'), $payload)
            ->assertRedirect(route('catalog.products.index'))
            ->assertSessionHasNoErrors();

        $product = Product::withoutTenantScope()->where('sku', $payload['sku'])->firstOrFail();

        $this->assertSame($tenantId, $product->tenant_id);
        $this->assertSame('Coffee beans', $product->name);
        $this->assertSame(ProductType::RawMaterial, $product->type);
        $this->assertSame('Arabica', $product->description);
        $this->assertTrue($product->active);
    }

    public function test_the_client_cannot_choose_the_tenant_of_a_product(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$foreignTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $payload = $this->payload(['tenant_id' => $foreignTenantId]);

        $this->actingAs($manager)
            ->post(route('catalog.products.store'), $payload)
            ->assertRedirect(route('catalog.products.index'));

        $product = Product::withoutTenantScope()->where('sku', $payload['sku'])->firstOrFail();

        $this->assertSame($tenantId, $product->tenant_id);
    }

    public function test_a_duplicate_sku_is_rejected_within_the_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createProduct($tenantId, ['sku' => 'DUP-1']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.store'), $this->payload(['sku' => 'DUP-1']))
            ->assertSessionHasErrors('sku');

        $this->assertSame(1, Product::withoutTenantScope()->where('sku', 'DUP-1')->count());
    }

    public function test_the_same_sku_can_exist_in_two_tenants(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);

        $this->createProduct($tenantA, ['sku' => 'SHARED-1']);
        $this->createProduct($tenantB, ['sku' => 'SHARED-1']);

        $this->assertSame(2, Product::withoutTenantScope()->where('sku', 'SHARED-1')->count());
    }

    public function test_a_manager_updates_a_product(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['sku' => 'OLD-1', 'name' => 'Old name']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('catalog.products.update', ['product' => $product->id]), $this->payload([
                'sku' => 'NEW-1',
                'name' => 'New name',
                'type' => ProductType::SemiFinished->value,
                'description' => null,
                'active' => false,
            ]))
            ->assertRedirect(route('catalog.products.index'))
            ->assertSessionHasNoErrors();

        $product->refresh();

        $this->assertSame('NEW-1', $product->sku);
        $this->assertSame('New name', $product->name);
        $this->assertSame(ProductType::SemiFinished, $product->type);
        $this->assertNull($product->description);
        $this->assertFalse($product->active);
    }

    public function test_a_product_can_keep_its_own_sku_during_an_update(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId, ['sku' => 'KEEP-1']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('catalog.products.update', ['product' => $product->id]), $this->payload([
                'sku' => 'KEEP-1',
                'name' => 'Renamed product',
            ]))
            ->assertRedirect(route('catalog.products.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed product', $product->refresh()->name);
    }

    public function test_a_manager_archives_a_product(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->delete(route('catalog.products.destroy', ['product' => $product->id]))
            ->assertRedirect(route('catalog.products.index'));

        $this->assertNull(Product::withoutTenantScope()->find($product->id));
        $this->assertNotNull(Product::withoutTenantScope()->onlyTrashed()->find($product->id));
    }

    public function test_a_cashier_cannot_view_or_manage_products(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->getJson(route('catalog.products.index'))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('catalog.products.store'), $this->payload())->assertForbidden();
    }

    public function test_an_accountant_cannot_view_or_manage_products(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)->getJson(route('catalog.products.index'))->assertForbidden();
        $this->actingAs($accountant)->postJson(route('catalog.products.store'), $this->payload())->assertForbidden();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidProducts(): iterable
    {
        yield 'missing sku' => [['sku' => ''], 'sku'];
        yield 'sku too long' => [['sku' => str_repeat('a', 65)], 'sku'];
        yield 'missing name' => [['name' => ''], 'name'];
        yield 'missing type' => [['type' => null], 'type'];
        yield 'unknown type' => [['type' => 'service'], 'type'];
        yield 'description too long' => [['description' => str_repeat('a', 5001)], 'description'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidProducts')]
    public function test_invalid_product_input_is_rejected(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.store'), array_replace($this->payload(), $overrides))
            ->assertSessionHasErrors($field);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'sku' => 'SKU-'.bin2hex(random_bytes(4)),
            'name' => 'Coffee beans',
            'type' => ProductType::RawMaterial->value,
            'description' => 'Arabica',
            'active' => true,
        ], $overrides);
    }
}
