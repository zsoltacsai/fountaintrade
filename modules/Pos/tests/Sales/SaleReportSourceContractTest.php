<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Pos\Contracts\SaleReportSource;
use FountainTrade\Pos\Contracts\SaleWindow;
use FountainTrade\Pos\Contracts\SaleWindowTotals;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SaleReportSourceContractTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_daily_totals_group_the_period_sales_by_day_and_skip_other_tenants(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($otherTenantId);

        $this->insertSale($tenantId, $locationId, '2026-12-02 09:00:00', [['Coffee', '1.500', 500, 635]]);
        $this->insertSale($tenantId, $locationId, '2026-12-02 18:30:00', [['Tea', '1.000', 200, 254]]);
        $this->insertSale($tenantId, $locationId, '2026-12-04 10:00:00', [['Coffee', '2.000', 1000, 1270]]);
        $this->insertSale($tenantId, $locationId, '2026-11-30 23:59:59', [['Coffee', '9.000', 9000, 9000]]);
        $this->insertSale($otherTenantId, $otherLocationId, '2026-12-02 09:00:00', [['Coffee', '5.000', 5000, 5000]]);
        $this->actAsTenant($tenantId);

        $days = $this->source()->dailyTotals(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'), 0);

        $this->assertCount(2, $days);
        $this->assertSame('2026-12-02', $days[0]->date);
        $this->assertSame(2, $days[0]->count);
        $this->assertSame(700, $days[0]->netTotal);
        $this->assertSame(889, $days[0]->grossTotal);
        $this->assertSame('2026-12-04', $days[1]->date);
        $this->assertSame(1270, $days[1]->grossTotal);
    }

    public function test_daily_totals_group_by_the_local_day_of_the_given_offset_and_exclude_the_upper_bound(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);

        $this->insertSale($tenantId, $locationId, '2026-12-31 22:59:59', [['Coffee', '1.000', 100, 127]]);
        $this->insertSale($tenantId, $locationId, '2026-12-31 23:30:00', [['Coffee', '1.000', 200, 254]]);
        $this->insertSale($tenantId, $locationId, '2026-12-31 23:00:00', [['Coffee', '1.000', 300, 381]]);
        $this->insertSale($tenantId, $locationId, '2027-01-01 23:00:00', [['Coffee', '1.000', 9000, 9000]]);
        $this->actAsTenant($tenantId);

        $days = $this->source()->dailyTotals(
            CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Budapest'),
            CarbonImmutable::parse('2027-01-02 00:00:00', 'Europe/Budapest'),
            3600,
        );

        $this->assertSame(['2026-12-31', '2027-01-01'], array_map(static fn ($day): string => $day->date, $days));
        $this->assertSame([1, 2], array_map(static fn ($day): int => $day->count, $days));

        $shortened = $this->source()->dailyTotals(
            CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Budapest'),
            CarbonImmutable::parse('2027-01-01 00:00:00', 'Europe/Budapest'),
            3600,
        );

        $this->assertSame(1, array_sum(array_map(static fn ($day): int => $day->count, $shortened)));
    }

    public function test_product_totals_sum_identical_descriptions_exactly_and_skip_other_tenants(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($otherTenantId);

        $this->insertSale($tenantId, $locationId, '2026-12-02 09:00:00', [['Coffee', '1.500', 500, 635], ['coffee', '1.000', 100, 127]]);
        $this->insertSale($tenantId, $locationId, '2026-12-03 09:00:00', [['Coffee', '0.250', 100, 127]]);
        $this->insertSale($otherTenantId, $otherLocationId, '2026-12-02 09:00:00', [['Coffee', '5.000', 5000, 5000]]);
        $this->actAsTenant($tenantId);

        $totals = [];

        foreach ($this->source()->productTotals(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01')) as $product) {
            $totals[$product->description] = [$product->quantity, $product->netTotal, $product->grossTotal];
        }

        ksort($totals);

        $this->assertSame(['Coffee' => ['1.750', 600, 762], 'coffee' => ['1.000', 100, 127]], $totals);
    }

    public function test_totals_are_never_summed_across_currencies(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->insertSale($tenantId, $locationId, '2026-12-02 09:00:00', [['Coffee', '1.000', 500, 635]]);
        $this->insertSale($tenantId, $locationId, '2026-12-02 10:00:00', [['Coffee', '2.000', 700, 889]], 'EUR');
        $this->actAsTenant($tenantId);

        $days = $this->source()->dailyTotals(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'), 0);

        $this->assertSame([['EUR', 889], ['HUF', 635]], array_map(static fn ($day): array => [$day->currencyCode, $day->grossTotal], $days));

        $products = [];

        foreach ($this->source()->productTotals(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01')) as $product) {
            $products[$product->currencyCode] = [$product->quantity, $product->grossTotal];
        }

        ksort($products);

        $this->assertSame(['EUR' => ['2.000', 889], 'HUF' => ['1.000', 635]], $products);
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $source = $this->source();

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $source->dailyTotals(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'), 0);
    }

    public function test_window_totals_sum_each_half_open_window_per_currency_for_the_current_tenant_only(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($otherTenantId);

        $this->insertSale($tenantId, $locationId, '2026-12-02 22:30:00', [['Late', '1.000', 100, 127]]);
        $this->insertSale($tenantId, $locationId, '2026-12-02 08:00:00', [['Early', '1.000', 200, 254]]);
        $this->insertSale($tenantId, $locationId, '2026-12-02 09:00:00', [['Euro', '1.000', 300, 300]], 'EUR');
        $this->insertSale($tenantId, $locationId, '2026-12-01 21:59:59', [['Before', '1.000', 900, 900]]);
        $this->insertSale($tenantId, $locationId, '2026-12-03 22:00:00', [['AtEnd', '1.000', 900, 900]]);
        $this->insertSale($otherTenantId, $otherLocationId, '2026-12-02 09:00:00', [['Other', '1.000', 5000, 5000]]);
        $this->actAsTenant($tenantId);

        $totals = $this->source()->windowTotals([
            new SaleWindow(CarbonImmutable::parse('2026-12-01 22:00:00', 'UTC'), CarbonImmutable::parse('2026-12-03 22:00:00', 'UTC')),
            new SaleWindow(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'), CarbonImmutable::parse('2026-12-02 12:00:00', 'UTC')),
            new SaleWindow(CarbonImmutable::parse('2026-12-10 00:00:00', 'UTC'), CarbonImmutable::parse('2026-12-11 00:00:00', 'UTC')),
        ]);

        $this->assertSame([
            [0, 'EUR', 1, 300],
            [1, 'EUR', 1, 300],
            [0, 'HUF', 2, 381],
            [1, 'HUF', 1, 254],
        ], array_map(static fn (SaleWindowTotals $row): array => [$row->window, $row->currencyCode, $row->count, $row->grossTotal], $totals));
    }

    public function test_window_totals_honour_the_timezone_of_the_window_bounds(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);

        $this->insertSale($tenantId, $locationId, '2026-12-01 23:30:00', [['Budapest midnight hour', '1.000', 100, 100]]);
        $this->actAsTenant($tenantId);

        $startsAt = CarbonImmutable::parse('2026-12-02 00:00:00', 'Europe/Budapest');
        $totals = $this->source()->windowTotals([new SaleWindow($startsAt, $startsAt->addDay())]);

        $this->assertCount(1, $totals);
        $this->assertSame(100, $totals[0]->grossTotal);
    }

    public function test_window_totals_are_empty_without_windows_or_sales(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->assertSame([], $this->source()->windowTotals([]));
        $this->assertSame([], $this->source()->windowTotals([new SaleWindow(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-02'))]));
    }

    public function test_a_window_cannot_end_before_it_starts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SaleWindow(CarbonImmutable::parse('2026-12-02'), CarbonImmutable::parse('2026-12-01'));
    }

    public function test_window_totals_require_a_tenant_context(): void
    {
        $source = $this->source();

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $source->windowTotals([new SaleWindow(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-02'))]);
    }

    private function source(): SaleReportSource
    {
        return $this->app->make(SaleReportSource::class);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: int, 3: int}>  $lines
     */
    private function insertSale(int $tenantId, int $locationId, string $completedAt, array $lines, string $currency = 'HUF'): void
    {
        $net = array_sum(array_column($lines, 2));
        $gross = array_sum(array_column($lines, 3));

        $saleId = (int) DB::table('pos_sales')->insertGetId([
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'customer_id' => null,
            'currency_code' => $currency,
            'payment_method' => 'cash',
            'net_total' => $net,
            'vat_total' => $gross - $net,
            'gross_total' => $gross,
            'paid_total' => $gross,
            'change_total' => 0,
            'note' => null,
            'actor_id' => null,
            'completed_at' => $completedAt,
            'created_at' => $completedAt,
            'updated_at' => $completedAt,
        ]);

        foreach ($lines as [$description, $quantity, $lineNet, $lineGross]) {
            DB::table('pos_sale_lines')->insert([
                'tenant_id' => $tenantId,
                'sale_id' => $saleId,
                'product_id' => null,
                'description' => $description,
                'quantity' => $quantity,
                'unit_price_net' => $lineNet,
                'vat_rate_basis_points' => 2700,
                'net_total' => $lineNet,
                'vat_total' => $lineGross - $lineNet,
                'gross_total' => $lineGross,
                'created_at' => $completedAt,
                'updated_at' => $completedAt,
            ]);
        }
    }
}
