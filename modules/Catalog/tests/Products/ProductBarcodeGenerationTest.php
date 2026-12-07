<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use App\Models\User;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Catalog\Services\BarcodeNormalizer;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductBarcodeGenerationTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_an_internal_ean13_is_generated_once_per_product(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $first = $this->createProduct($tenantId, ['sku' => 'G-1']);
        $second = $this->createProduct($tenantId, ['sku' => 'G-2']);
        $this->actAsTenant($tenantId);

        $one = $this->actingAs($manager)->postJson(route('catalog.products.barcode.generate', ['product' => $first->id]))->assertCreated()->json('barcode');
        $two = $this->actingAs($manager)->postJson(route('catalog.products.barcode.generate', ['product' => $second->id]))->assertCreated()->json('barcode');

        $this->assertMatchesRegularExpression('/^200\d{10}$/', $one);
        $this->assertTrue(BarcodeNormalizer::checksumValid($one));
        $this->assertTrue(BarcodeNormalizer::checksumValid($two));
        $this->assertNotSame($one, $two);
        $this->assertSame($one, $first->refresh()->load('barcodes')->primaryBarcode());
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.product.updated', 'subject_id' => $first->id]);

        $this->actingAs($manager)->postJson(route('catalog.products.barcode.generate', ['product' => $first->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('barcode');
        $this->assertSame(2, ProductBarcode::query()->count());
    }

    public function test_the_sequence_skips_codes_that_are_already_taken_and_is_per_tenant(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $taken = $this->createProduct($tenantA, ['sku' => 'T-1']);
        $target = $this->createProduct($tenantA, ['sku' => 'T-2']);
        $foreign = $this->createProduct($tenantB, ['sku' => 'F-1']);
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $taken->id]), ['sku' => 'T-1', 'name' => 'Taken', 'type' => 'finished_good', 'barcode' => '2000000000015'])->assertOk();

        $generated = $this->actingAs($manager)->postJson(route('catalog.products.barcode.generate', ['product' => $target->id]))->assertCreated()->json('barcode');
        $this->assertSame('2000000000022', $generated);

        $this->actAsTenant($tenantB);
        $this->app->forgetScopedInstances();
        $this->assertSame('2000000000015', $this->actingAs($otherManager)->postJson(route('catalog.products.barcode.generate', ['product' => $foreign->id]))->assertCreated()->json('barcode'));
        $this->actingAs($otherManager)->postJson(route('catalog.products.barcode.generate', ['product' => $target->id]))->assertNotFound();
    }

    public function test_a_cashier_cannot_generate_barcodes(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $cashier = User::factory()->create();
        $this->joinCatalogTenant($tenantId, $cashier, SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->postJson(route('catalog.products.barcode.generate', ['product' => $product->id]))->assertForbidden();
        $this->actingAs($cashier)->getJson(route('catalog.labels.index', ['ids' => [$product->id]]))->assertForbidden();
    }

    public function test_the_labels_page_renders_symbols_prices_and_copies_for_own_products_only(): void
    {
        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantA);
        $this->actingAs($manager)->postJson(route('catalog.products.store'), ['sku' => 'L-1', 'name' => 'Label one', 'type' => 'finished_good', 'barcode' => '4006381333931', 'sale_price_gross' => '1270', 'vat_rate_code' => 'standard'])->assertCreated();
        $plain = $this->createProduct($tenantA, ['sku' => 'L-2', 'name' => 'Label two']);
        $foreign = $this->createProduct($tenantB, ['sku' => 'L-3', 'name' => 'Foreign']);
        $one = (int) Product::query()->where('sku', 'L-1')->value('id');

        $this->actingAs($manager)->getJson(route('catalog.labels.index', ['ids' => [$one, $plain->id, $foreign->id], 'copies' => 3]))
            ->assertOk()
            ->assertJsonCount(2, 'labels')
            ->assertJsonPath('copies', 3)
            ->assertJsonPath('labels.0.sku', 'L-1')
            ->assertJsonPath('labels.0.price', '1270')
            ->assertJsonPath('labels.1.barcode', null)
            ->assertJsonPath('labels.1.barcode_svg', null);

        $this->actingAs($manager)->get(route('catalog.labels.index', ['ids' => [$one]]))
            ->assertInertia(fn (Assert $page): Assert => $page->component('catalog/Labels')->has('labels', 1)->where('labels.0.barcode', '4006381333931'));
    }
}
