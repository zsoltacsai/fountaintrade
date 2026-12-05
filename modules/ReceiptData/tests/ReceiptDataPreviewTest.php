<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithTenants;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class ReceiptDataPreviewTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;
    use SeedsCoreVatReferenceData;

    public function test_daily_preview_builds_on_sales_returns_and_storno_with_receipt_numbers_and_vat_identity(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        $this->seedCoreVatReferenceData();
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapStandardRate($tenantId);

        $firstSale = $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, '2'))
            ->assertCreated()
            ->assertJsonPath('sale.receipt_number', 'FT-000001');

        $this->actingAs($owner)
            ->postJson(route('pos.returns.store', ['sale' => (int) $firstSale->json('sale.id')]), [
                'refund_method' => 'card',
                'lines' => [['sale_line_id' => (int) $firstSale->json('sale.lines.0.id'), 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('return.receipt_number', 'FT-000002');

        $secondSale = $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, '1'))
            ->assertCreated()
            ->assertJsonPath('sale.receipt_number', 'FT-000003');

        $this->actingAs($owner)
            ->postJson(route('pos.returns.storno', ['sale' => (int) $secondSale->json('sale.id')]), ['refund_method' => 'card'])
            ->assertCreated()
            ->assertJsonPath('return.type', 'storno')
            ->assertJsonPath('return.receipt_number', 'FT-000004');

        $this->actingAs($owner)
            ->get(route('receipt-data.settings', ['date' => now('Europe/Budapest')->format('Y-m-d')]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('receipt-data/Settings')
                ->where('preview.saleDocumentCount', 2)
                ->where('preview.modifyingDocumentCount', 2)
                ->where('preview.totalNetMinor', 1000)
                ->where('preview.totalVatMinor', 270)
                ->where('preview.totalGrossMinor', 1270)
                ->has('preview.vatCategories', 1)
                ->where('preview.vatCategories.0.vat_rate_code', 'standard')
                ->where('preview.vatCategories.0.vat_treatment', 'standard')
                ->where('preview.vatCategories.0.vat_rate_basis_points', 2700)
                ->where('preview.vatCategories.0.nav_category_name', 'A')
                ->where('preview.vatCategories.0.sale_net_minor', 3000)
                ->where('preview.vatCategories.0.sale_vat_minor', 810)
                ->where('preview.vatCategories.0.sale_gross_minor', 3810)
                ->where('preview.vatCategories.0.modifying_net_minor', -2000)
                ->where('preview.vatCategories.0.modifying_vat_minor', -540)
                ->where('preview.vatCategories.0.modifying_gross_minor', -2540)
                ->where('preview.vatCategories.0.total_net_minor', 1000)
                ->where('preview.vatCategories.0.total_vat_minor', 270)
                ->where('preview.vatCategories.0.total_gross_minor', 1270)
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration', 'modifying_document_serials']));
    }

    public function test_daily_preview_keeps_blocking_a_return_whose_original_sale_line_has_no_vat_identity(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        $this->seedCoreVatReferenceData();
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapStandardRate($tenantId);

        $sale = $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, '1'))
            ->assertCreated();

        $this->actingAs($owner)
            ->postJson(route('pos.returns.storno', ['sale' => (int) $sale->json('sale.id')]), ['refund_method' => 'card'])
            ->assertCreated();

        DB::table('pos_sale_lines')->update(['vat_rate_code' => null, 'vat_treatment' => null]);
        DB::table('pos_return_lines')->update(['vat_rate_code' => null, 'vat_treatment' => null]);

        $this->actingAs($owner)
            ->get(route('receipt-data.settings', ['date' => now('Europe/Budapest')->format('Y-m-d')]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.saleDocumentCount', 1)
                ->where('preview.modifyingDocumentCount', 1)
                ->where('preview.totalGrossMinor', 0)
                ->where('preview.blockingRequirements', [
                    'receipt_serial_mapping',
                    'issuing_software_registration',
                    'modifying_document_serials',
                    'legacy_vat_identity',
                    'nav_vat_category_mapping',
                ]));
    }

    public function test_vat_rates_resolve_on_the_budapest_calendar_day_for_sales_and_the_daily_preview(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        $this->seedCoreVatReferenceData();
        DB::table('core_vat_rates')->where('country_code', 'HU')->where('code', 'standard')->update(['valid_to' => '2026-12-31']);
        $standard = (array) DB::table('core_vat_rates')->where('country_code', 'HU')->where('code', 'standard')->first();
        unset($standard['id']);
        DB::table('core_vat_rates')->insert(array_merge($standard, [
            'rate_basis_points' => 2800,
            'valid_from' => '2027-01-01',
            'valid_to' => null,
        ]));
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'));
        $this->mapStandardRate($tenantId);

        $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, '1'))
            ->assertCreated()
            ->assertJsonPath('sale.lines.0.vat_rate_bp', 2800)
            ->assertJsonPath('sale.gross_total', 1280);

        $this->actingAs($owner)
            ->get(route('receipt-data.settings', ['date' => '2027-01-01']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.saleDocumentCount', 1)
                ->where('preview.vatCategories.0.vat_rate_basis_points', 2800)
                ->where('preview.vatCategories.0.nav_category_name', 'A')
                ->where('preview.vatCategories.0.sale_gross_minor', 1280)
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration']));
    }

    public function test_preview_amounts_are_formatted_by_the_money_formatter_in_the_active_language(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        $this->seedCoreVatReferenceData();
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapStandardRate($tenantId);

        $sale = $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, '3'))
            ->assertCreated();
        $this->actingAs($owner)
            ->postJson(route('pos.returns.storno', ['sale' => (int) $sale->json('sale.id')]), ['refund_method' => 'card'])
            ->assertCreated();
        $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, '8'))
            ->assertCreated();

        $date = now('Europe/Budapest')->format('Y-m-d');

        foreach (['hu', 'en'] as $locale) {
            $this->actingAs($owner)
                ->withSession(['locale' => $locale])
                ->get(route('receipt-data.settings', ['date' => $date]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('preview.totalGrossFormatted', Money::ofMinor(10160, 'HUF')->format($locale))
                    ->where('preview.vatCategories.0.sale_gross_formatted', Money::ofMinor(13970, 'HUF')->format($locale))
                    ->where('preview.vatCategories.0.modifying_gross_formatted', Money::ofMinor(-3810, 'HUF')->format($locale))
                    ->where('preview.vatCategories.0.total_gross_formatted', Money::ofMinor(10160, 'HUF')->format($locale)));
        }

        $this->actingAs($owner)
            ->withSession(['locale' => 'hu'])
            ->get(route('receipt-data.settings', ['date' => $date]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.vatCategories.0.total_gross_formatted', fn (string $formatted): bool => preg_match('/^10\s160\s/u', $formatted) === 1));
    }

    public function test_saved_vat_mappings_are_listed_without_any_nav_call(): void
    {
        Http::preventStrayRequests();
        $this->enableFeature('receipt-data.enyugta');
        $this->seedCoreVatReferenceData();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->mapStandardRate($tenantId);

        $this->actingAs($owner)
            ->get(route('receipt-data.settings'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('referenceData', null)
                ->has('vatMappings', 1)
                ->where('vatMappings.0.vat_rate_code', 'standard')
                ->where('vatMappings.0.nav_category_name', 'A'));

        Http::assertNothingSent();
    }

    private function mapStandardRate(int $tenantId): void
    {
        $rate = $this->app->make(VatRateResolver::class)->resolve('HU', 'standard', BudapestCalendarDay::of(now()));

        $this->assertTrue($this->app->make(NavVatCategoryMappings::class)->save(
            $tenantId,
            $rate,
            'A',
            CarbonImmutable::parse('2020-01-01', 'Europe/Budapest'),
            null,
        ));
    }

    private function createLocation(int $tenantId): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(3)),
            'name' => 'Main location',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function salePayload(int $locationId, string $quantity): array
    {
        return [
            'location_id' => $locationId,
            'customer_id' => null,
            'payment_method' => 'card',
            'cash_received' => null,
            'note' => null,
            'lines' => [[
                'product_sku' => null,
                'description' => 'Manual line',
                'quantity' => $quantity,
                'unit_price' => '1000',
                'vat_rate_code' => 'standard',
            ]],
        ];
    }
}
