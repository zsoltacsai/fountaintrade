<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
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
}
