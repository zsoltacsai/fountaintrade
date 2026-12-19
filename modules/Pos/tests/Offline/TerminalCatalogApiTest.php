<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class TerminalCatalogApiTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    /**
     * @return array{0: int, 1: int, 2: string}
     */
    private function terminal(): array
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.offline');
        [, $token] = $this->pairedDevice($tenantId, $locationId);

        return [$tenantId, $locationId, $token];
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function fetchCatalog(string $token, string $query = ''): TestResponse
    {
        return $this->getJson(route('pos.api.catalog').$query, ['Authorization' => 'Bearer '.$token]);
    }

    public function test_the_catalog_needs_a_device_token_and_the_offline_flag(): void
    {
        [$tenantId, , $token] = $this->terminal();

        $this->getJson(route('pos.api.catalog'))->assertUnauthorized();

        $this->actAsTenant($tenantId);
        $this->disableFeature('pos.offline');

        $this->fetchCatalog($token)->assertNotFound();
    }

    public function test_it_lists_the_tenants_active_products_with_price_basis_and_vat(): void
    {
        [$tenantId, $locationId, $token] = $this->terminal();
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $gross = $this->createProduct($tenantId, ['sku' => 'COFFEE', 'name' => 'Coffee', 'unit' => 'db', 'price_currency' => 'HUF', 'sale_price_gross' => 1270, 'vat_rate_code' => 'standard']);
        $this->createProduct($tenantId, ['sku' => 'NET-ONLY', 'name' => 'Net only', 'price_currency' => 'HUF', 'sale_price_net' => 1000, 'vat_rate_code' => 'standard']);
        $this->createProduct($tenantId, ['sku' => 'NO-PRICE', 'name' => 'No price']);
        $this->createProduct($otherTenantId, ['sku' => 'FOREIGN', 'name' => 'Foreign']);

        $response = $this->fetchCatalog($token)->assertOk();

        /** @var list<array<string, mixed>> $list */
        $list = $response->json('products');
        $products = array_column($list, null, 'sku');
        $skus = array_keys($products);
        sort($skus);
        $this->assertSame(['COFFEE', 'NET-ONLY', 'NO-PRICE'], $skus);
        $this->assertSame($gross, $products['COFFEE']['id']);
        $this->assertSame('1270', $products['COFFEE']['price']);
        $this->assertSame('gross', $products['COFFEE']['price_basis']);
        $this->assertSame('db', $products['COFFEE']['unit']);
        $this->assertSame('standard', $products['COFFEE']['vat_rate_code']);
        $this->assertTrue($products['COFFEE']['active']);
        $this->assertSame('1000', $products['NET-ONLY']['price']);
        $this->assertSame('net', $products['NET-ONLY']['price_basis']);
        $this->assertNull($products['NO-PRICE']['price']);
        $this->assertNull($products['NO-PRICE']['price_basis']);

        $response->assertJsonPath('complete', true)
            ->assertJsonPath('next', null)
            ->assertJsonPath('currency.code', 'HUF')
            ->assertJsonPath('currency.fraction_digits', 0)
            ->assertJsonPath('location.id', $locationId)
            ->assertJsonPath('settings.sale_sound', false);

        /** @var list<array<string, mixed>> $rateList */
        $rateList = $response->json('vat_rates');
        $rates = array_column($rateList, null, 'code');
        $this->assertSame(2700, $rates['standard']['rate_basis_points']);
        $this->assertNotEmpty($response->json('server_time'));
    }

    public function test_it_pages_with_a_cursor_and_reports_archived_products_as_inactive(): void
    {
        [$tenantId, , $token] = $this->terminal();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
        $first = $this->createProduct($tenantId, ['sku' => 'P-1', 'updated_at' => '2026-12-01 10:00:00']);
        $second = $this->createProduct($tenantId, ['sku' => 'P-2', 'updated_at' => '2026-12-01 10:00:00']);
        $third = $this->createProduct($tenantId, ['sku' => 'P-3', 'updated_at' => '2026-12-01 10:05:00']);

        $page = $this->fetchCatalog($token, '?limit=2')->assertOk();
        $this->assertSame([$first, $second], array_column($page->json('products'), 'id'));
        $this->assertFalse($page->json('complete'));
        $this->assertSame($second, $page->json('next.after_id'));

        $query = '?'.http_build_query(['updated_after' => $page->json('next.updated_after'), 'after_id' => $page->json('next.after_id'), 'limit' => 2]);
        $rest = $this->fetchCatalog($token, $query)->assertOk();
        $this->assertSame([$third], array_column($rest->json('products'), 'id'));
        $this->assertTrue($rest->json('complete'));

        DB::table('catalog_products')->where('id', $first)->update(['deleted_at' => '2026-12-01 11:00:00', 'updated_at' => '2026-12-01 11:00:00']);

        $delta = $this->fetchCatalog($token, '?'.http_build_query(['updated_after' => '2026-12-01T10:30:00+00:00']))->assertOk();
        $this->assertSame([$first], array_column($delta->json('products'), 'id'));
        $this->assertFalse($delta->json('products.0.active'));
    }

    public function test_the_final_page_hands_out_a_resume_cursor_that_rereads_a_recent_same_second_change(): void
    {
        [$tenantId, , $token] = $this->terminal();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
        $first = $this->createProduct($tenantId, ['sku' => 'P-1', 'updated_at' => '2026-12-01 10:00:00']);
        $second = $this->createProduct($tenantId, ['sku' => 'P-2', 'updated_at' => '2026-12-01 10:00:00']);

        $page = $this->fetchCatalog($token)->assertOk();
        $this->assertTrue($page->json('complete'));
        $this->assertNull($page->json('resume.after_id'));
        $resumeAt = CarbonImmutable::parse($page->json('resume.updated_after'));
        $this->assertTrue($resumeAt->lessThan(CarbonImmutable::parse('2026-12-01 10:00:00')));

        DB::table('catalog_products')->where('id', $first)->update(['name' => 'Renamed', 'updated_at' => '2026-12-01 10:00:00']);

        $legacy = $this->fetchCatalog($token, '?'.http_build_query(['updated_after' => '2026-12-01T10:00:00+00:00', 'after_id' => $second]))->assertOk();
        $this->assertSame([], $legacy->json('products'));

        $resumed = $this->fetchCatalog($token, '?'.http_build_query(['updated_after' => $page->json('resume.updated_after')]))->assertOk();
        $this->assertContains($first, array_column($resumed->json('products'), 'id'));
    }

    public function test_the_resume_cursor_of_an_old_final_page_points_at_the_last_product(): void
    {
        [$tenantId, , $token] = $this->terminal();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
        $this->createProduct($tenantId, ['sku' => 'P-1', 'updated_at' => '2026-12-01 09:00:00']);
        $last = $this->createProduct($tenantId, ['sku' => 'P-2', 'updated_at' => '2026-12-01 09:30:00']);

        $page = $this->fetchCatalog($token)->assertOk();

        $this->assertSame($last, $page->json('resume.after_id'));
        $this->assertSame(CarbonImmutable::parse('2026-12-01 09:30:00')->toIso8601String(), CarbonImmutable::parse($page->json('resume.updated_after'))->toIso8601String());
    }

    public function test_a_tenant_without_the_catalog_module_gets_no_catalog_on_the_device_api(): void
    {
        [$tenantId, , $token] = $this->terminal();
        $this->createProduct($tenantId, ['sku' => 'P-1', 'name' => 'Alpha']);

        $this->fetchCatalog($token)->assertOk();

        $this->actAsTenant($tenantId);
        $this->app->make(Entitlements::class)->disableModuleForTenant($tenantId, 'catalog');

        $this->fetchCatalog($token)
            ->assertForbidden()
            ->assertJsonPath('code', 'catalog_not_entitled');
    }

    public function test_the_sale_sound_follows_the_flag_and_the_setting(): void
    {
        [$tenantId, , $token] = $this->terminal();
        $this->enableFeature('pos.sale-sound');
        $this->actAsTenant($tenantId);
        $this->app->make(PosSettings::class)->set(PosSettings::SALE_SOUND, true);

        $this->fetchCatalog($token)->assertOk()->assertJsonPath('settings.sale_sound', true);
    }

    public function test_the_document_kind_follows_the_tenants_receipt_name_setting(): void
    {
        [$tenantId, , $token] = $this->terminal();
        $this->actAsTenant($tenantId);

        $this->fetchCatalog($token)->assertOk()->assertJsonPath('settings.document_kind', 'slip');

        $this->app->make(PosSettings::class)->set(PosSettings::USE_RECEIPT_NAME, true);

        $this->fetchCatalog($token)->assertOk()->assertJsonPath('settings.document_kind', 'receipt');
    }

    public function test_the_document_kind_of_one_tenant_does_not_reach_another_tenants_device(): void
    {
        [$tenantA] = $this->terminal();
        $this->actAsTenant($tenantA);
        $this->app->make(PosSettings::class)->set(PosSettings::USE_RECEIPT_NAME, true);

        [$tenantB, , $tokenB] = $this->terminal();
        $this->assertNotSame($tenantA, $tenantB);
        $this->actAsTenant($tenantB);

        $this->fetchCatalog($tokenB)->assertOk()->assertJsonPath('settings.document_kind', 'slip');
    }

    public function test_the_catalog_request_counts_as_a_server_contact(): void
    {
        [, , $token] = $this->terminal();
        DB::table('pos_devices')->update(['last_contact_at' => null]);

        $this->fetchCatalog($token)->assertOk();

        $this->assertNotNull(DB::table('pos_devices')->value('last_contact_at'));
    }

    public function test_invalid_catalog_parameters_are_rejected(): void
    {
        [, , $token] = $this->terminal();

        $this->fetchCatalog($token, '?limit=0')->assertStatus(422);
        $this->fetchCatalog($token, '?after_id=-1')->assertStatus(422);
        $this->fetchCatalog($token, '?updated_after=not-a-date')->assertStatus(422);
    }
}
