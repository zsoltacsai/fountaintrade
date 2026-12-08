<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use App\Models\User;
use FountainTrade\Catalog\Contracts\PriceChangeSource;
use FountainTrade\Catalog\Contracts\ProductPriceHistory;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductPriceChanged;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class ProductPriceHistoryTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge(['sku' => 'PH-1', 'name' => 'History', 'type' => ProductType::FinishedGood->value], $override);
    }

    public function test_price_changes_are_recorded_with_their_source_and_actor(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        Event::fake([ProductPriceChanged::class]);

        $this->actingAs($manager)->postJson(route('catalog.products.store'), $this->payload(['sale_price_net' => '1000', 'vat_rate_code' => 'standard']))->assertCreated();
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();

        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), $this->payload(['sale_price_net' => '1200', 'vat_rate_code' => 'standard']))->assertOk();
        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), $this->payload(['name' => 'Renamed', 'sale_price_net' => '1200', 'vat_rate_code' => 'standard']))->assertOk();

        $changes = $this->app->make(ProductPriceHistory::class)->forProduct($product->id);

        $this->assertCount(2, $changes);
        $this->assertSame('1200', $changes[0]->salePriceNet?->majorAmount());
        $this->assertSame('1524', $changes[0]->salePriceGross?->majorAmount());
        $this->assertSame('1000', $changes[1]->salePriceNet?->majorAmount());
        $this->assertSame(PriceChangeSource::Manual, $changes[0]->source);
        $this->assertSame($manager->id, $changes[0]->actorId);
        Event::assertDispatchedTimes(ProductPriceChanged::class, 2);
    }

    public function test_a_product_without_prices_has_no_history_and_clearing_prices_is_recorded(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('catalog.products.store'), $this->payload())->assertCreated();
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();
        $history = $this->app->make(ProductPriceHistory::class);
        $this->assertCount(0, $history->forProduct($product->id));

        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), $this->payload(['purchase_price_net' => '300']))->assertOk();
        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), $this->payload(['purchase_price_net' => null]))->assertOk();

        $changes = $history->forProduct($product->id);
        $this->assertCount(2, $changes);
        $this->assertNull($changes[0]->purchasePriceNet);
        $this->assertSame('300', $changes[1]->purchasePriceNet?->majorAmount());
    }

    public function test_the_endpoint_returns_the_history_for_a_viewer_and_isolates_tenants(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantA);
        $this->actingAs($manager)->postJson(route('catalog.products.store'), $this->payload(['sale_price_gross' => '1270', 'vat_rate_code' => 'standard']))->assertCreated();
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();

        $this->actingAs($manager)->getJson(route('catalog.products.price-history', ['product' => $product->id]))
            ->assertOk()
            ->assertJsonPath('changes.0.sale_price_gross', '1270')
            ->assertJsonPath('changes.0.sale_price_net', '1000')
            ->assertJsonPath('changes.0.source', 'manual');

        $this->actAsTenant($tenantB);
        $this->actingAs($otherManager)->getJson(route('catalog.products.price-history', ['product' => $product->id]))->assertNotFound();
    }

    public function test_the_history_is_removed_with_the_product_and_hidden_from_a_cashier(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $cashier = User::factory()->create();
        $this->joinCatalogTenant($tenantId, $cashier, SystemRole::Cashier);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->postJson(route('catalog.products.store'), $this->payload(['sale_price_net' => '500']))->assertCreated();
        $product = Product::query()->where('sku', 'PH-1')->firstOrFail();

        $this->actingAs($cashier)->getJson(route('catalog.products.price-history', ['product' => $product->id]))->assertForbidden();

        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))->assertOk();
        $this->assertDatabaseCount('catalog_price_history', 1);
    }
}
