<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductDeletion;
use FountainTrade\Catalog\Services\ProductIssue;
use FountainTrade\Catalog\Services\ProductPricing;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductReviewFixesTest extends TestCase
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
     * @return list<int>
     */
    private function changedIds(string $since): array
    {
        return array_map(
            static fn (ProductData $product): int => $product->id,
            $this->app->make(ProductCatalog::class)->changedSince(CarbonImmutable::parse($since)),
        );
    }

    public function test_a_barcode_only_change_moves_the_product_into_the_change_feed(): void
    {
        $this->travelTo('2026-12-14 10:00:00');
        $id = (int) $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input())->assertCreated()->json('product.id');

        $this->travelTo('2026-12-14 11:00:00');
        $this->assertSame([], $this->changedIds('2026-12-14 10:30:00'));

        $this->actingAs($this->manager)
            ->putJson(route('catalog.products.update', ['product' => $id]), $this->input(['barcode' => '5991234567893']))
            ->assertOk();
        $this->assertSame([$id], $this->changedIds('2026-12-14 10:30:00'));

        $this->travelTo('2026-12-14 12:00:00');
        $this->actingAs($this->manager)
            ->putJson(route('catalog.products.update', ['product' => $id]), $this->input(['barcode' => null, 'secondary_barcodes' => []]))
            ->assertOk();
        $this->assertSame([$id], $this->changedIds('2026-12-14 11:30:00'));
    }

    public function test_generating_a_barcode_and_moving_one_between_products_touches_every_affected_product(): void
    {
        $this->travelTo('2026-12-14 10:00:00');
        $first = (int) $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sku' => 'A-1', 'barcode' => '5991234567893']))->assertCreated()->json('product.id');
        $second = (int) $this->actingAs($this->manager)->postJson(route('catalog.products.store'), $this->input(['sku' => 'B-1']))->assertCreated()->json('product.id');

        $this->travelTo('2026-12-14 11:00:00');
        $this->actingAs($this->manager)
            ->putJson(route('catalog.products.update', ['product' => $first]), $this->input(['sku' => 'A-1', 'barcode' => null, 'secondary_barcodes' => []]))
            ->assertOk();

        $this->travelTo('2026-12-14 12:00:00');
        $this->actingAs($this->manager)
            ->putJson(route('catalog.products.update', ['product' => $second]), $this->input(['sku' => 'B-1', 'barcode' => '5991234567893']))
            ->assertOk();

        $this->assertSame([$second], $this->changedIds('2026-12-14 11:30:00'));
        $this->assertSame([$first, $second], $this->changedIds('2026-12-14 10:30:00'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function ambiguousPriceProvider(): array
    {
        return [
            'dot thousands' => ['12.990'],
            'comma thousands' => ['12,990'],
            'comma thousands with currency' => ['12,990 Ft'],
            'short group' => ['1.270'],
            'sub unit' => ['0.400'],
        ];
    }

    #[DataProvider('ambiguousPriceProvider')]
    public function test_an_ambiguous_grouped_or_sub_unit_price_is_rejected_instead_of_rounded(string $price): void
    {
        $this->actingAs($this->manager)
            ->postJson(route('catalog.products.store'), $this->input(['sale_price_gross' => $price, 'vat_rate_code' => 'standard']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale_price_gross');

        $this->assertSame(0, DB::table('catalog_products')->count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unambiguousPriceProvider(): array
    {
        return [
            'plain' => ['12990', '12990'],
            'spaced' => ['12 990', '12990'],
            'with currency' => ['12990 Ft', '12990'],
            'whole decimals' => ['12990.00', '12990'],
            'four digit decimal' => ['1234.567', '1235'],
            'documented rounding' => ['1270.5', '1271'],
        ];
    }

    #[DataProvider('unambiguousPriceProvider')]
    public function test_an_unambiguous_price_is_stored_as_documented(string $price, string $expectedGross): void
    {
        $this->actingAs($this->manager)
            ->postJson(route('catalog.products.store'), $this->input(['sale_price_gross' => $price, 'vat_rate_code' => 'standard']))
            ->assertCreated()
            ->assertJsonPath('product.sale_price_gross', $expectedGross);
    }

    public function test_the_catalog_http_surface_needs_the_catalog_module(): void
    {
        $this->actingAs($this->manager)->getJson(route('catalog.products.index'))->assertOk();

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'catalog');

        $this->actingAs($this->manager)->getJson(route('catalog.products.index'))->assertForbidden();
        $this->actingAs($this->manager)
            ->postJson(route('catalog.products.store'), $this->input())
            ->assertForbidden();
        $this->assertSame(0, DB::table('catalog_products')->count());
    }

    public function test_the_change_feed_of_the_catalog_contract_needs_the_catalog_module(): void
    {
        $this->assertSame([], $this->changedIds('2026-01-01 00:00:00'));

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'catalog');

        $this->expectException(CatalogUnavailable::class);

        $this->app->make(ProductCatalog::class)->changedSince(CarbonImmutable::parse('2026-01-01 00:00:00'));
    }

    public function test_a_hard_deleted_product_reaches_the_change_feed_as_an_archived_tombstone(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $kept = $this->createProduct($this->tenantId, ['sku' => 'KEPT-1']);
        $gone = $this->createProduct($this->tenantId, ['sku' => 'GONE-1', 'name' => 'Gone item']);
        $goneId = $gone->id;

        $this->travelTo('2026-12-01 11:00:00');
        $this->app->make(ProductDeletion::class)->delete($gone, null);
        $this->travelBack();

        $this->assertNull(Product::query()->withTrashed()->find($goneId));

        $catalog = $this->app->make(ProductCatalog::class);
        $delta = $catalog->changedSince(CarbonImmutable::parse('2026-12-01 10:30:00'));

        $this->assertCount(1, $delta);
        $this->assertSame($goneId, $delta[0]->id);
        $this->assertSame('GONE-1', $delta[0]->sku);
        $this->assertTrue($delta[0]->archived);
        $this->assertFalse($delta[0]->active);
        $this->assertSame('2026-12-01T11:00:00+00:00', $delta[0]->updatedAt?->toIso8601String());
        $this->assertSame([], $catalog->changedSince($delta[0]->updatedAt, $goneId));
        $this->assertSame([$kept->id], array_map(static fn (ProductData $product): int => $product->id, $catalog->changedSince(null)));
    }

    public function test_the_tombstones_of_another_tenant_stay_invisible(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->travelTo('2026-12-01 10:00:00');
        $foreign = $this->createProduct($otherTenantId, ['sku' => 'FOREIGN-1']);
        $this->actAsTenant($otherTenantId);
        $this->app->make(ProductDeletion::class)->delete($foreign, null);
        $this->travelBack();

        $this->actAsTenant($this->tenantId);

        $this->assertSame([], $this->changedIds('2026-11-01 00:00:00'));
    }

    public function test_a_computed_gross_above_the_price_limit_is_an_invalid_price(): void
    {
        $result = $this->app->make(ProductPricing::class)->resolve(['sale_price_net' => '999999999999', 'vat_rate_code' => 'standard'], null);

        $this->assertSame(['invalid_price'], array_map(static fn (ProductIssue $issue): string => $issue->code, $result->issues));
        $this->assertNull($result->saleGross);
    }

    #[DataProvider('nonTextPrices')]
    public function test_a_non_text_price_is_an_invalid_price_and_not_a_silent_clear(mixed $value): void
    {
        $result = $this->app->make(ProductPricing::class)->resolve(['sale_price_net' => $value], null);

        $this->assertSame(['invalid_price'], array_map(static fn (ProductIssue $issue): string => $issue->code, $result->issues));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function nonTextPrices(): array
    {
        return ['array' => [['1000']], 'boolean' => [true]];
    }

    public function test_clearing_the_net_price_with_a_vat_rate_clears_the_whole_sale_price(): void
    {
        $product = $this->createProduct($this->tenantId, [
            'sale_price_net' => 1000,
            'sale_price_gross' => 1270,
            'vat_rate_code' => 'standard',
            'price_currency' => 'HUF',
        ]);

        $result = $this->app->make(ProductPricing::class)->resolve(['sale_price_net' => null], $product);

        $this->assertSame([], $result->issues);
        $this->assertNull($result->saleNet);
        $this->assertNull($result->saleGross);
    }

    public function test_an_unauthorised_user_gets_forbidden_before_any_validation_error(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->postJson(route('catalog.products.store'), [])->assertForbidden();
        $this->actingAs($cashier)->postJson(route('catalog.brands.store'), [])->assertForbidden();
        $this->actingAs($cashier)->postJson(route('catalog.categories.store'), [])->assertForbidden();
    }
}
