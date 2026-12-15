<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BarcodeLookupTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_the_lookup_routes_are_hidden_while_the_flag_is_off(): void
    {
        [$tenantId, $manager, $locationId] = $this->till(enableFlag: false);

        $this->actingAs($manager)->getJson(route('pos.products.barcode', ['code' => '5998000000012', 'location_id' => $locationId]))->assertNotFound();
        $this->actingAs($manager)->getJson(route('pos.products.search', ['q' => 'cola', 'location_id' => $locationId]))->assertNotFound();
        $this->actingAs($manager)->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => []])->assertNotFound();

        $this->assertGreaterThan(0, $tenantId);
    }

    public function test_a_tenant_without_the_pos_entitlement_is_refused(): void
    {
        [$tenantId, $manager, $locationId] = $this->till(plan: null);

        $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => '5998000000012', 'location_id' => $locationId]))
            ->assertForbidden();

        $this->assertGreaterThan(0, $tenantId);
    }

    public function test_a_guest_cannot_look_up_products(): void
    {
        $this->enableFeature('pos.barcode-sale');

        $this->getJson(route('pos.products.search', ['q' => 'cola', 'location_id' => 1]))->assertUnauthorized();
    }

    public function test_a_user_without_the_sell_permission_is_refused(): void
    {
        [$tenantId, , $locationId] = $this->till();
        $accountant = $this->addTenantMember($tenantId, SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)
            ->getJson(route('pos.products.barcode', ['code' => '5998000000012', 'location_id' => $locationId]))
            ->assertForbidden();
        $this->actingAs($accountant)
            ->getJson(route('pos.products.search', ['q' => 'cola', 'location_id' => $locationId]))
            ->assertForbidden();
        $this->actingAs($accountant)
            ->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => []])
            ->assertForbidden();
    }

    public function test_a_known_barcode_returns_the_product_with_price_vat_and_stock(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $productId = $this->product($tenantId, 'Cola 0.5l', 'COLA-05', ['sale_price_gross' => 499, 'vat_rate_code' => 'standard', 'unit' => 'pcs'], '5998000000012');
        $this->setStock($tenantId, $locationId, $productId, '12.000');

        $response = $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => " 5998000000012\n", 'location_id' => $locationId]))
            ->assertOk();

        $response->assertJsonPath('product.sku', 'COLA-05')
            ->assertJsonPath('product.name', 'Cola 0.5l')
            ->assertJsonPath('product.price', '499')
            ->assertJsonPath('product.price_basis', 'gross')
            ->assertJsonPath('product.vat_rate_code', 'standard')
            ->assertJsonPath('product.unit', 'pcs')
            ->assertJsonPath('product.barcode', '5998000000012')
            ->assertJsonPath('product.stock', '12.000');
        $this->assertArrayNotHasKey('id', $response->json('product'));
    }

    public function test_an_unknown_barcode_is_a_clear_not_found(): void
    {
        [, $manager, $locationId] = $this->till();

        $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => '4006381333931', 'location_id' => $locationId]))
            ->assertNotFound()
            ->assertJsonPath('code', 'unknown');
    }

    public function test_an_inactive_or_archived_product_cannot_be_sold(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $this->product($tenantId, 'Retired', 'OLD-1', ['active' => false], '5998000000029');
        $this->product($tenantId, 'Archived', 'OLD-2', ['deleted_at' => now()], '5998000000036');

        foreach (['5998000000029', '5998000000036'] as $code) {
            $this->actingAs($manager)
                ->getJson(route('pos.products.barcode', ['code' => $code, 'location_id' => $locationId]))
                ->assertStatus(422)
                ->assertJsonPath('code', 'inactive');
        }
    }

    public function test_the_barcode_field_also_accepts_an_exact_sku(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $this->product($tenantId, 'Water', 'WATER-1', [], '5998000000043');

        $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => 'WATER-1', 'location_id' => $locationId]))
            ->assertOk()
            ->assertJsonPath('product.name', 'Water');
    }

    public function test_the_products_of_another_tenant_are_not_reachable(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        [$otherTenantId] = $this->till();
        $this->product($otherTenantId, 'Foreign cola', 'FOREIGN-1', [], '5998000000050');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => '5998000000050', 'location_id' => $locationId]))
            ->assertNotFound();
        $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => 'FOREIGN-1', 'location_id' => $locationId]))
            ->assertNotFound();
        $this->actingAs($manager)
            ->getJson(route('pos.products.search', ['q' => 'Foreign', 'location_id' => $locationId]))
            ->assertOk()
            ->assertJsonCount(0, 'products');
    }

    public function test_a_location_of_another_tenant_is_rejected(): void
    {
        [$tenantId, $manager] = $this->till();
        [$otherTenantId] = $this->till();
        $foreignLocation = $this->createLocation($otherTenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => '5998000000012', 'location_id' => $foreignLocation]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('location_id');
        $this->actingAs($manager)
            ->getJson(route('pos.products.search', ['q' => 'cola', 'location_id' => $foreignLocation]))
            ->assertStatus(422);
    }

    public function test_the_search_matches_name_sku_and_barcode_and_ranks_exact_matches_first(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $this->product($tenantId, 'Cola zero', 'BEV-2', [], '5998000000067');
        $this->product($tenantId, 'Diet cola', 'BEV-3');
        $this->product($tenantId, 'Cola', 'COLA', []);
        $this->product($tenantId, 'Retired cola', 'BEV-4', ['active' => false]);

        $names = $this->actingAs($manager)
            ->getJson(route('pos.products.search', ['q' => 'cola', 'location_id' => $locationId]))
            ->assertOk()
            ->json('products.*.name');

        $this->assertSame(['Cola', 'Cola zero', 'Diet cola'], $names);

        $this->actingAs($manager)
            ->getJson(route('pos.products.search', ['q' => '5998000000067', 'location_id' => $locationId]))
            ->assertOk()
            ->assertJsonPath('products.0.sku', 'BEV-2');
    }

    public function test_the_search_result_list_is_short_and_needs_a_real_term(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();

        for ($index = 1; $index <= 14; $index++) {
            $this->product($tenantId, sprintf('Widget %02d', $index), sprintf('W-%02d', $index));
        }

        $this->actingAs($manager)
            ->getJson(route('pos.products.search', ['q' => 'widget', 'location_id' => $locationId]))
            ->assertOk()
            ->assertJsonCount(10, 'products');

        $this->actingAs($manager)
            ->getJson(route('pos.products.search', ['q' => 'w', 'location_id' => $locationId]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('q');
    }

    public function test_the_lookup_is_rate_limited(): void
    {
        [, $manager, $locationId] = $this->till();

        for ($attempt = 0; $attempt < 240; $attempt++) {
            $this->actingAs($manager)
                ->getJson(route('pos.products.barcode', ['code' => '4006381333931', 'location_id' => $locationId]))
                ->assertNotFound();
        }

        $this->actingAs($manager)
            ->getJson(route('pos.products.barcode', ['code' => '4006381333931', 'location_id' => $locationId]))
            ->assertStatus(429);
    }

    public function test_the_sale_page_tells_the_client_whether_the_barcode_till_is_on(): void
    {
        [, $manager] = $this->till(enableFlag: false);

        $this->actingAs($manager)->getJson(route('pos.index'))->assertOk();
        $this->actingAs($manager)
            ->get(route('pos.index'))
            ->assertInertia(fn ($page) => $page->where('barcodeSaleEnabled', false));

        $this->enableFeature('pos.barcode-sale');

        $this->actingAs($manager)
            ->get(route('pos.index'))
            ->assertInertia(fn ($page) => $page->where('barcodeSaleEnabled', true));
    }

    /**
     * @return array{0: int, 1: User, 2: int}
     */
    private function till(bool $enableFlag = true, ?PlanSlug $plan = PlanSlug::Premium): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);

        if ($plan !== null) {
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan);
        } else {
            DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->delete();
            $this->app->make(Entitlements::class)->forget($tenantId);
        }

        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        if ($enableFlag) {
            $this->enableFeature('pos.barcode-sale');
        }

        return [$tenantId, $manager, $locationId];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(int $tenantId, string $name, string $sku, array $attributes = [], ?string $barcode = null): int
    {
        $productId = $this->createProduct($tenantId, array_merge([
            'name' => $name,
            'sku' => $sku,
            'price_currency' => 'HUF',
        ], $attributes));

        if ($barcode !== null) {
            DB::table('catalog_product_barcodes')->insert([
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'barcode' => $barcode,
                'barcode_key' => str_pad($barcode, 14, '0', STR_PAD_LEFT),
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $productId;
    }
}
