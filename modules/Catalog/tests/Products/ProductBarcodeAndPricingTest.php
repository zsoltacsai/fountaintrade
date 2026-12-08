<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductAttributeChecks;
use FountainTrade\Catalog\Services\ProductInputNormalizer;
use FountainTrade\Catalog\Services\ProductIssue;
use FountainTrade\Catalog\Services\ProductPricing;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class ProductBarcodeAndPricingTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');

        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function input(array $extra = []): array
    {
        return array_merge(['sku' => 'P-1', 'name' => 'Alpha', 'type' => ProductType::FinishedGood->value], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return TestResponse<Response>
     */
    private function store(array $extra = []): TestResponse
    {
        return $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input($extra));
    }

    public function test_barcodes_are_stored_normalized_with_leading_zeros_and_one_primary(): void
    {
        $response = $this->store(['barcode' => ' 0012 3456-78905 ', 'secondary_barcodes' => ['5998000000012', '0036000291452']])->assertCreated();

        $response->assertJsonPath('product.barcode', '0012345678905')
            ->assertJsonPath('product.secondary_barcodes', ['5998000000012', '0036000291452']);

        $rows = DB::table('catalog_product_barcodes')->orderBy('id')->get();
        $this->assertCount(3, $rows);
        $this->assertSame(['0012345678905'], $rows->where('is_primary', 1)->pluck('barcode')->all());
        $this->assertSame('00012345678905', $rows[0]->barcode_key);
    }

    public function test_a_barcode_is_unique_within_the_tenant_even_across_gtin_forms(): void
    {
        $this->store(['barcode' => '036000291452'])->assertCreated();

        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sku' => 'P-2', 'barcode' => '0036000291452']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('barcode');

        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sku' => 'P-3', 'secondary_barcodes' => '036000291452']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('secondary_barcodes');

        $this->assertSame(1, Product::query()->count());
    }

    public function test_the_same_barcode_may_exist_in_another_tenant(): void
    {
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->store(['barcode' => '5998000000012'])->assertCreated();

        $this->actAsTenant($otherTenant);

        $this->actingAs($otherManager)->postJson(route('catalog.products.store'), $this->input(['barcode' => '5998000000012']))->assertCreated();
        $this->assertSame(2, DB::table('catalog_product_barcodes')->where('barcode', '5998000000012')->count());
    }

    public function test_a_wrong_check_digit_is_a_warning_and_a_malformed_barcode_is_an_error(): void
    {
        $this->store(['barcode' => '4006381333932'])
            ->assertCreated()
            ->assertJsonPath('warnings.0.code', 'barcode_checksum');

        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sku' => 'P-2', 'barcode' => '5.998E+12']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('barcode');
    }

    public function test_changing_the_primary_barcode_keeps_the_old_one_and_an_absent_key_changes_nothing(): void
    {
        $id = $this->store(['barcode' => '5998000000012'])->assertCreated()->json('product.id');

        $this->actingAs($this->manager)->putJson(route('catalog.products.update', ['product' => $id]), $this->input(['barcode' => '4006381333931']))
            ->assertOk()
            ->assertJsonPath('product.barcode', '4006381333931')
            ->assertJsonPath('product.secondary_barcodes', ['5998000000012']);

        $this->actingAs($this->manager)->putJson(route('catalog.products.update', ['product' => $id]), $this->input(['name' => 'Renamed']))
            ->assertOk()
            ->assertJsonPath('product.barcode', '4006381333931')
            ->assertJsonPath('product.secondary_barcodes', ['5998000000012']);

        $this->actingAs($this->manager)->putJson(route('catalog.products.update', ['product' => $id]), $this->input(['barcode' => null, 'secondary_barcodes' => []]))
            ->assertOk()
            ->assertJsonPath('product.barcode', null)
            ->assertJsonPath('product.secondary_barcodes', []);
    }

    public function test_deleting_a_product_removes_its_barcodes(): void
    {
        $id = $this->store(['barcode' => '5998000000012'])->assertCreated()->json('product.id');

        $this->actingAs($this->manager)->deleteJson(route('catalog.products.destroy', ['product' => $id]))->assertOk();

        $this->assertSame(1, DB::table('catalog_product_barcodes')->count());
    }

    public function test_the_net_price_derives_the_gross_price_and_the_other_way_round(): void
    {
        $this->store(['sale_price_net' => '1000', 'vat_rate_code' => 'standard'])
            ->assertCreated()
            ->assertJsonPath('product.sale_price_net', '1000')
            ->assertJsonPath('product.sale_price_gross', '1270')
            ->assertJsonPath('product.price_currency', 'HUF');

        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sku' => 'P-2', 'sale_price_gross' => '1 270 Ft', 'vat_rate_code' => 'standard']))
            ->assertCreated()
            ->assertJsonPath('product.sale_price_net', '1000')
            ->assertJsonPath('product.sale_price_gross', '1270');
    }

    public function test_huf_amounts_are_rounded_to_whole_forints_and_decimal_commas_are_accepted(): void
    {
        $this->store(['sale_price_net' => '787,4', 'purchase_price_net' => '500.5', 'vat_rate_code' => 'standard'])
            ->assertCreated()
            ->assertJsonPath('product.sale_price_net', '787')
            ->assertJsonPath('product.sale_price_gross', '999')
            ->assertJsonPath('product.purchase_price_net', '501');
    }

    public function test_both_prices_must_agree_with_the_vat_rate_within_the_tolerance(): void
    {
        $this->store(['sale_price_net' => '787', 'sale_price_gross' => '1000', 'vat_rate_code' => 'standard'])->assertCreated();

        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sku' => 'P-2', 'sale_price_net' => '1000', 'sale_price_gross' => '1180', 'vat_rate_code' => 'standard']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale_price_gross');
    }

    public function test_negative_malformed_and_unknown_vat_inputs_are_rejected(): void
    {
        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sale_price_net' => '-5']))
            ->assertUnprocessable()->assertJsonValidationErrors('sale_price_net');
        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['purchase_price_net' => '12abc']))
            ->assertUnprocessable()->assertJsonValidationErrors('purchase_price_net');
        $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['vat_rate_code' => 'ajt']))
            ->assertUnprocessable()->assertJsonValidationErrors('vat_rate_code');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_exempt_statuses_are_vat_rates_with_a_treatment_and_no_derived_price(): void
    {
        $this->store(['sale_price_net' => '1000', 'vat_rate_code' => 'aam'])
            ->assertCreated()
            ->assertJsonPath('product.sale_price_gross', '1000');

        $product = $this->app->make(ProductCatalog::class)->findBySku('P-1');

        $this->assertNotNull($product);
        $this->assertSame(VatTreatment::SubjectExempt, $product->vatTreatment);
        $this->assertSame(0, $product->vatRateBasisPoints);
    }

    public function test_the_catalog_contract_exposes_unit_barcodes_prices_and_the_vat_rate(): void
    {
        $this->store([
            'unit' => 'db',
            'barcode' => '5998000000012',
            'secondary_barcodes' => ['4006381333931'],
            'sale_price_net' => '1000',
            'purchase_price_net' => '600',
            'vat_rate_code' => 'reduced_2',
        ])->assertCreated();

        $catalog = $this->app->make(ProductCatalog::class);
        $data = $catalog->findByBarcode('4006381333931');

        $this->assertNotNull($data);
        $this->assertSame('P-1', $data->sku);
        $this->assertSame('pcs', $data->unit);
        $this->assertSame('5998000000012', $data->primaryBarcode);
        $this->assertSame(['4006381333931'], $data->secondaryBarcodes);
        $this->assertSame(['5998000000012', '4006381333931'], $data->barcodes());
        $net = $data->salePriceNet;
        $gross = $data->salePriceGross;
        $purchase = $data->purchasePriceNet;
        $this->assertNotNull($net);
        $this->assertNotNull($gross);
        $this->assertNotNull($purchase);
        $this->assertSame('HUF', $net->currencyCode());
        $this->assertSame(1000, $net->minorAmount());
        $this->assertSame(1050, $gross->minorAmount());
        $this->assertSame(600, $purchase->minorAmount());
        $this->assertSame('reduced_2', $data->vatRateCode);
        $this->assertSame(500, $data->vatRateBasisPoints);
        $this->assertSame(VatTreatment::Reduced, $data->vatTreatment);
        $this->assertNull($catalog->findByBarcode('not a barcode'));
        $this->assertNull($catalog->findByBarcode('9999999999999'));
    }

    public function test_barcode_lookup_never_crosses_tenants(): void
    {
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $this->store(['barcode' => '5998000000012'])->assertCreated();

        $this->actAsTenant($otherTenant);

        $this->assertNull($this->app->make(ProductCatalog::class)->findByBarcode('5998000000012'));
    }

    public function test_the_catalog_contract_follows_the_tenant_after_the_scope_is_reset(): void
    {
        [$german] = $this->tenantWithMember(SystemRole::Manager);
        DB::table('tenants')->where('id', $german)->update(['country_code' => 'DE', 'currency_code' => 'EUR']);
        $this->createProduct($this->tenantId, ['sku' => 'HU-1', 'sale_price_net' => 1000, 'price_currency' => 'HUF', 'vat_rate_code' => 'standard']);
        $this->createProduct($german, ['sku' => 'DE-1', 'sale_price_net' => 1000, 'price_currency' => 'EUR', 'vat_rate_code' => 'standard']);

        $hungarian = $this->app->make(ProductCatalog::class)->findBySku('HU-1');
        $this->assertSame(2700, $hungarian?->vatRateBasisPoints);
        $this->assertSame('HUF', $this->app->make(ProductPricing::class)->currencyCode());

        $this->app->forgetScopedInstances();
        $this->actAsTenant($german);

        $catalog = $this->app->make(ProductCatalog::class);
        $this->assertNull($catalog->findBySku('HU-1'));
        $data = $catalog->findBySku('DE-1');
        $this->assertNotNull($data);
        $this->assertSame(1900, $data->vatRateBasisPoints);
        $this->assertSame('DE', $this->app->make(ProductPricing::class)->countryCode());
        $this->assertSame('EUR', $this->app->make(ProductPricing::class)->currencyCode());
    }

    public function test_a_float_barcode_beyond_the_float_precision_is_rejected_not_dropped(): void
    {
        $this->assertSame('5998000000012', $this->app->make(ProductInputNormalizer::class)->barcode(5998000000012));
        $this->assertSame('5.998E+15', $this->app->make(ProductInputNormalizer::class)->barcode(5.998E+15));

        $issues = $this->app->make(ProductAttributeChecks::class)->check(['barcode' => $this->app->make(ProductInputNormalizer::class)->barcode(5.998E+15)], null);

        $this->assertSame(['invalid_barcode'], array_map(static fn (ProductIssue $issue): string => $issue->code, $issues));
    }

    public function test_a_cashier_cannot_write_the_new_fields(): void
    {
        $cashier = User::factory()->create();
        $this->joinCatalogTenant($this->tenantId, $cashier, SystemRole::Cashier);

        $this->actingAs($cashier)->postJson(route('catalog.products.store'), $this->input(['barcode' => '5998000000012']))->assertForbidden();
        $this->assertSame(0, DB::table('catalog_product_barcodes')->count());
    }
}
