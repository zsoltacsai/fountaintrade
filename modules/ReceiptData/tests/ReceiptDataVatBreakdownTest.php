<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\InteractsWithTenants;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class ReceiptDataVatBreakdownTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;
    use SeedsCoreVatReferenceData;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->enableFeature('receipt-data.enyugta');
        $this->seedCoreVatReferenceData();
    }

    public function test_mixed_rates_are_summed_per_category_from_the_stored_line_amounts(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapRate($tenantId, 'standard', 'A');
        $this->mapRate($tenantId, 'reduced_2', 'C');

        $sale = $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                ['101', 'standard'],
                ['10', 'reduced_2'],
                ['101', 'standard'],
                ['10', 'reduced_2'],
                ['101', 'standard'],
                ['10', 'reduced_2'],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.net_total', 333)
            ->assertJsonPath('sale.vat_total', 84)
            ->assertJsonPath('sale.gross_total', 417);

        $this->assertSame([27, 1, 27, 1, 27, 1], array_column($sale->json('sale.lines'), 'vat_total'));

        $this->previewFor($owner, now('Europe/Budapest')->format('Y-m-d'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('preview.vatCategories', 2)
                ->where('preview.vatCategories.0.vat_rate_code', 'reduced_2')
                ->where('preview.vatCategories.0.nav_category_name', 'C')
                ->where('preview.vatCategories.0.total_net_minor', 30)
                ->where('preview.vatCategories.0.total_vat_minor', 3)
                ->where('preview.vatCategories.0.total_gross_minor', 33)
                ->where('preview.vatCategories.1.vat_rate_code', 'standard')
                ->where('preview.vatCategories.1.nav_category_name', 'A')
                ->where('preview.vatCategories.1.sale_net_minor', 303)
                ->where('preview.vatCategories.1.sale_vat_minor', 81)
                ->where('preview.vatCategories.1.sale_gross_minor', 384)
                ->where('preview.vatCategories.1.modifying_gross_minor', 0)
                ->where('preview.totalNetMinor', 333)
                ->where('preview.totalVatMinor', 84)
                ->where('preview.totalGrossMinor', 417)
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration']));
    }

    public function test_category_vat_is_not_recomputed_from_the_category_net(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapRate($tenantId, 'standard', 'A');

        $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [['101', 'standard'], ['101', 'standard'], ['101', 'standard']]))
            ->assertCreated();

        $recomputedFromCategoryNet = Money::ofMinor(303, 'HUF')->percentage(2700)->minorAmount();
        $this->assertSame(82, $recomputedFromCategoryNet);

        $this->previewFor($owner, now('Europe/Budapest')->format('Y-m-d'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.vatCategories.0.total_vat_minor', 81)
                ->where('preview.vatCategories.0.total_gross_minor', 384)
                ->where('preview.totalGrossMinor', 384));
    }

    public function test_returning_a_line_in_pieces_nets_every_component_to_zero(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapRate($tenantId, 'standard', 'A');

        $sale = $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [['101', 'standard', '3']]))
            ->assertCreated()
            ->assertJsonPath('sale.net_total', 303)
            ->assertJsonPath('sale.vat_total', 82)
            ->assertJsonPath('sale.gross_total', 385);
        $lineId = (int) $sale->json('sale.lines.0.id');
        $returnedGross = [];

        foreach (range(1, 3) as $ignored) {
            $returnedGross[] = $this->actingAs($owner)
                ->postJson(route('pos.returns.store', ['sale' => (int) $sale->json('sale.id')]), [
                    'refund_method' => 'card',
                    'lines' => [['sale_line_id' => $lineId, 'quantity' => '1']],
                ])
                ->assertCreated()
                ->json('return.gross_total');
        }

        $this->assertSame([128, 128, 129], $returnedGross);

        $this->previewFor($owner, now('Europe/Budapest')->format('Y-m-d'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.saleDocumentCount', 1)
                ->where('preview.modifyingDocumentCount', 3)
                ->where('preview.vatCategories.0.sale_net_minor', 303)
                ->where('preview.vatCategories.0.sale_vat_minor', 82)
                ->where('preview.vatCategories.0.sale_gross_minor', 385)
                ->where('preview.vatCategories.0.modifying_net_minor', -303)
                ->where('preview.vatCategories.0.modifying_vat_minor', -82)
                ->where('preview.vatCategories.0.modifying_gross_minor', -385)
                ->where('preview.vatCategories.0.total_net_minor', 0)
                ->where('preview.vatCategories.0.total_vat_minor', 0)
                ->where('preview.vatCategories.0.total_gross_minor', 0)
                ->where('preview.totalNetMinor', 0)
                ->where('preview.totalVatMinor', 0)
                ->where('preview.totalGrossMinor', 0));
    }

    public function test_an_empty_day_and_zero_amount_lines_give_zero_totals(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapRate($tenantId, 'standard', 'A');
        $date = now('Europe/Budapest')->format('Y-m-d');

        $this->previewFor($owner, $date)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.totalNetMinor', 0)
                ->where('preview.totalVatMinor', 0)
                ->where('preview.totalGrossMinor', 0)
                ->has('preview.vatCategories', 0)
                ->where('preview.blockingRequirements', []));

        $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [['0', 'standard']]))
            ->assertCreated()
            ->assertJsonPath('sale.gross_total', 0);

        $this->previewFor($owner, $date)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.saleDocumentCount', 1)
                ->has('preview.vatCategories', 1)
                ->where('preview.vatCategories.0.total_net_minor', 0)
                ->where('preview.vatCategories.0.total_vat_minor', 0)
                ->where('preview.vatCategories.0.total_gross_minor', 0)
                ->where('preview.totalGrossMinor', 0)
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration']));
    }

    public function test_a_missing_vat_mapping_is_reported_as_a_blocker_and_keeps_the_amounts(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapRate($tenantId, 'standard', 'A');

        $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [['1000', 'standard'], ['1000', 'reduced_2']]))
            ->assertCreated();

        $this->previewFor($owner, now('Europe/Budapest')->format('Y-m-d'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('preview.vatCategories', 2)
                ->where('preview.vatCategories.0.vat_rate_code', 'reduced_2')
                ->where('preview.vatCategories.0.nav_category_name', null)
                ->where('preview.vatCategories.0.total_net_minor', 1000)
                ->where('preview.vatCategories.0.total_vat_minor', 50)
                ->where('preview.vatCategories.0.total_gross_minor', 1050)
                ->where('preview.vatCategories.1.nav_category_name', 'A')
                ->where('preview.totalGrossMinor', 2320)
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration', 'nav_vat_category_mapping']));
    }

    public function test_inconsistent_stored_amounts_block_the_preview_instead_of_failing(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapRate($tenantId, 'standard', 'A');
        $date = now('Europe/Budapest')->format('Y-m-d');

        $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [['1000', 'standard']]))
            ->assertCreated();

        DB::table('pos_sale_lines')->update(['gross_total' => 1271]);

        $this->previewFor($owner, $date)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration', 'amount_inconsistency']));

        DB::table('pos_sale_lines')->update(['gross_total' => 1270]);
        DB::table('pos_sales')->update(['vat_total' => 269]);

        $this->previewFor($owner, $date)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration', 'amount_inconsistency']));
    }

    public function test_the_breakdown_formats_net_vat_and_gross_in_the_active_language(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->mapRate($tenantId, 'standard', 'A');

        $this->actingAs($owner)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [['10000', 'standard']]))
            ->assertCreated();

        foreach (['hu', 'en'] as $locale) {
            $this->actingAs($owner)
                ->withSession(['locale' => $locale])
                ->get(route('receipt-data.settings', ['date' => now('Europe/Budapest')->format('Y-m-d')]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('preview.totalNetFormatted', Money::ofMinor(10000, 'HUF')->format($locale))
                    ->where('preview.totalVatFormatted', Money::ofMinor(2700, 'HUF')->format($locale))
                    ->where('preview.totalGrossFormatted', Money::ofMinor(12700, 'HUF')->format($locale))
                    ->where('preview.vatCategories.0.total_net_formatted', Money::ofMinor(10000, 'HUF')->format($locale))
                    ->where('preview.vatCategories.0.total_vat_formatted', Money::ofMinor(2700, 'HUF')->format($locale))
                    ->where('preview.vatCategories.0.total_gross_formatted', Money::ofMinor(12700, 'HUF')->format($locale))
                    ->where('preview.vatCategories.0.sale_gross_formatted', Money::ofMinor(12700, 'HUF')->format($locale)));
        }

        $this->actingAs($owner)
            ->withSession(['locale' => 'hu'])
            ->get(route('receipt-data.settings', ['date' => now('Europe/Budapest')->format('Y-m-d')]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.totalNetFormatted', fn (string $formatted): bool => preg_match('/^10\s000\s/u', $formatted) === 1));
    }

    public function test_the_breakdown_and_the_vat_mapping_stay_inside_the_tenant(): void
    {
        [$tenantA, $ownerA] = $this->tenantWithMember();
        [$tenantB, $ownerB] = $this->tenantWithMember();
        $locationA = $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        $date = now('Europe/Budapest')->format('Y-m-d');

        $this->actAsTenant($tenantB);
        $this->mapRate($tenantB, 'standard', 'A');
        $this->actingAs($ownerB)
            ->postJson(route('pos.store'), $this->salePayload($locationB, [['5000', 'standard']]))
            ->assertCreated();

        $this->actAsTenant($tenantA);
        $this->actingAs($ownerA)
            ->postJson(route('pos.store'), $this->salePayload($locationA, [['1000', 'standard']]))
            ->assertCreated();

        $this->previewFor($ownerA, $date)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.saleDocumentCount', 1)
                ->where('preview.totalNetMinor', 1000)
                ->where('preview.totalVatMinor', 270)
                ->where('preview.totalGrossMinor', 1270)
                ->where('preview.vatCategories.0.nav_category_name', null)
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration', 'nav_vat_category_mapping']));

        $this->actAsTenant($tenantB);
        $this->previewFor($ownerB, $date)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.saleDocumentCount', 1)
                ->where('preview.totalNetMinor', 5000)
                ->where('preview.totalVatMinor', 1350)
                ->where('preview.totalGrossMinor', 6350)
                ->where('preview.vatCategories.0.nav_category_name', 'A')
                ->where('preview.blockingRequirements', ['receipt_serial_mapping', 'issuing_software_registration']));

        Http::assertNothingSent();
    }

    /**
     * @return TestResponse<Response>
     */
    private function previewFor(User $user, string $date): TestResponse
    {
        return $this->actingAs($user)
            ->get(route('receipt-data.settings', ['date' => $date]))
            ->assertOk();
    }

    private function mapRate(int $tenantId, string $rateCode, string $navCategory): void
    {
        $rate = $this->app->make(VatRateResolver::class)->resolve('HU', $rateCode, BudapestCalendarDay::of(now()));

        $this->assertTrue($this->app->make(NavVatCategoryMappings::class)->save(
            $tenantId,
            $rate,
            $navCategory,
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
     * @param  list<array{0: string, 1: string, 2?: string}>  $lines
     * @return array<string, mixed>
     */
    private function salePayload(int $locationId, array $lines): array
    {
        return [
            'location_id' => $locationId,
            'customer_id' => null,
            'payment_method' => 'card',
            'cash_received' => null,
            'note' => null,
            'lines' => array_map(static fn (array $line): array => [
                'product_sku' => null,
                'description' => 'Manual line',
                'quantity' => $line[2] ?? '1',
                'unit_price' => $line[0],
                'vat_rate_code' => $line[1],
            ], $lines),
        ];
    }
}
