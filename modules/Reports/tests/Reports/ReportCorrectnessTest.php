<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Reports;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Reports\ReportPeriod;
use FountainTrade\Reports\Reports\ReportService;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReportCorrectnessTest extends TestCase
{
    use InteractsWithReportTenants;
    use RefreshDatabase;

    private const array LINE = ['description' => 'Coffee', 'quantity' => '1.000', 'unit_price_net' => 1000, 'vat_rate_bp' => 2700, 'net_total' => 1000, 'vat_total' => 270, 'gross_total' => 1270];

    public function test_a_sale_after_local_midnight_belongs_to_the_local_day_month_and_year(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->createSale($tenantId, $locationId, '2026-12-31 23:30:00', [self::LINE]);
        $this->createPurchase($tenantId, $locationId, 'Night Supplier', '2026-12-31 23:30:00', 1000, 270, 1270);
        $this->createInvoice($tenantId, '2026-12-31 23:30:00', 'Night Buyer', 1000, 270, 1270);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('reports.index', ['from' => '2027-01-01', 'to' => '2027-01-01']))
            ->assertOk()
            ->assertJsonPath('sales.count', 1)
            ->assertJsonPath('sales.daily.0.date', '2027-01-01')
            ->assertJsonPath('purchases.count', 1)
            ->assertJsonPath('purchases.rows.0.received_at', '2027-01-01')
            ->assertJsonPath('invoices.count', 1);

        $this->actingAs($manager)
            ->getJson(route('reports.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonPath('sales.count', 0)
            ->assertJsonPath('purchases.count', 0)
            ->assertJsonPath('invoices.count', 0);
    }

    public function test_returns_are_netted_on_the_local_day_they_were_taken_back_and_shown_separately(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $saleId = $this->createSale($tenantId, $locationId, '2026-12-05 10:00:00', [self::LINE]);
        $this->createReturn($tenantId, $locationId, $saleId, '2026-12-05 11:00:00', 500, 135, 635);
        $this->createReturn($tenantId, $locationId, $saleId, '2026-12-07 23:30:00', 1000, 270, 1270);
        $this->createReturn($tenantId, $locationId, $saleId, '2026-12-05 12:00:00', 400, 108, 508, 'EUR');
        $this->createReturn($tenantId, $locationId, $saleId, '2027-01-10 12:00:00', 100, 27, 127);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)->getJson(route('reports.index', $this->reportQuery()))->assertOk();

        $response->assertJsonPath('sales.count', 1)
            ->assertJsonPath('sales.gross_total', 1270)
            ->assertJsonPath('sales.returns_count', 2)
            ->assertJsonPath('sales.returns_net_total', 1500)
            ->assertJsonPath('sales.returns_vat_total', 405)
            ->assertJsonPath('sales.returns_gross_total', 1905)
            ->assertJsonPath('sales.turnover_net_total', -500)
            ->assertJsonPath('sales.turnover_vat_total', -135)
            ->assertJsonPath('sales.turnover_gross_total', -635)
            ->assertJsonPath('sales.other_currencies.EUR', 1)
            ->assertJsonPath('sales.daily.0.date', '2026-12-05')
            ->assertJsonPath('sales.daily.0.returns_gross_total', 635)
            ->assertJsonPath('sales.daily.0.turnover_gross_total', 635)
            ->assertJsonPath('sales.daily.1.date', '2026-12-08')
            ->assertJsonPath('sales.daily.1.count', 0)
            ->assertJsonPath('sales.daily.1.returns_gross_total', 1270)
            ->assertJsonPath('sales.daily.1.turnover_gross_total', -1270);

        $rows = $this->csvRows('sales', $manager);

        $this->assertSame(['date', 'sales', 'net', 'vat', 'gross', 'returns', 'returns_net', 'returns_vat', 'returns_gross', 'turnover_net', 'turnover_vat', 'turnover_gross'], $rows[0]);
        $this->assertSame(['TOTAL', '1', '1000', '270', '1270', '2', '1500', '405', '1905', '-500', '-135', '-635'], $rows[3]);
    }

    public function test_numbers_stay_numbers_in_the_csv_while_formulas_stay_protected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, 'SKU-1', '-1+1');
        $this->createStockLevel($tenantId, $locationId, $productId, '-2.000');
        $this->actAsTenant($tenantId);

        $rows = $this->csvRows('stock', $manager);

        $this->assertSame('-2.000', $rows[1][3]);
        $this->assertSame("'-1+1", $rows[1][2]);
    }

    public function test_a_report_viewer_sees_every_section_without_the_source_module_permissions(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $locationId = $this->createLocation($tenantId);
        $this->createSale($tenantId, $locationId, '2026-12-05 10:00:00', [self::LINE]);
        $this->createPurchase($tenantId, $locationId, 'Visible Supplier', '2026-12-06 08:00:00', 1000, 270, 1270);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)
            ->getJson(route('reports.index', $this->reportQuery()))
            ->assertOk()
            ->assertJsonPath('sales.count', 1)
            ->assertJsonPath('purchases.count', 1);
    }

    public function test_the_default_period_is_the_calendar_day_of_the_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'));

        $this->actingAs($manager)
            ->getJson(route('reports.index'))
            ->assertOk()
            ->assertJsonPath('period.from', '2027-01-01')
            ->assertJsonPath('period.to', '2027-01-01');
    }

    public function test_the_period_splits_at_the_daylight_saving_change(): void
    {
        $period = ReportPeriod::fromInput('2026-03-28', '2026-03-30', 'Europe/Budapest');
        $segments = $period->segments();

        $this->assertCount(2, $segments);
        $this->assertSame([3600, 7200], array_map(static fn ($segment): int => $segment->utcOffsetSeconds, $segments));
        $this->assertSame('2026-03-29 01:00:00', $segments[0]->endsAt->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-27 23:00:00', $segments[0]->startsAt->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-30 22:00:00', $segments[1]->endsAt->utc()->format('Y-m-d H:i:s'));
    }

    public function test_daily_rows_follow_the_local_day_across_the_daylight_saving_change(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);

        foreach (['2026-03-28 22:59:00', '2026-03-28 23:30:00', '2026-03-29 21:59:00', '2026-03-29 22:00:00'] as $moment) {
            $this->createSale($tenantId, $locationId, $moment, [self::LINE]);
        }

        $this->actAsTenant($tenantId);

        $report = $this->app->make(ReportService::class)->sales(ReportPeriod::fromInput('2026-03-28', '2026-03-30', 'Europe/Budapest'), 'HUF');

        $this->assertSame(['2026-03-28' => 1, '2026-03-29' => 2, '2026-03-30' => 1], array_column(array_map(static fn ($row): array => [$row->date, $row->count], $report->daily), 1, 0));
        $this->assertSame(4, $report->count);
    }

    public function test_the_csv_keeps_a_backslash_quote_pair_inside_one_cell(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $name = 'Acme\\";=1+1;\\"x';
        $this->createPurchase($tenantId, $locationId, $name, '2026-12-10 08:00:00', 2000, 540, 2540);
        $this->actAsTenant($tenantId);

        $csv = $this->actingAs($manager)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => 'purchases']))
            ->assertOk()
            ->streamedContent();

        $cells = str_getcsv(explode("\n", trim($csv))[1], ';', '"', '');

        $this->assertCount(6, $cells);
        $this->assertSame($name, $cells[1]);
    }

    public function test_the_csv_lists_the_documents_left_out_because_of_another_currency(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->createSale($tenantId, $locationId, '2026-12-05 10:00:00', [self::LINE]);
        $this->createSale($tenantId, $locationId, '2026-12-05 11:00:00', [self::LINE], 'EUR');
        $this->createSale($tenantId, $locationId, '2026-12-05 12:00:00', [self::LINE], 'EUR');
        $this->createPurchase($tenantId, $locationId, 'Forint Supplier', '2026-12-06 08:00:00', 1000, 270, 1270);
        $this->createPurchase($tenantId, $locationId, 'Euro Supplier', '2026-12-06 09:00:00', 3000, 810, 3810, 'EUR');
        $this->actAsTenant($tenantId);

        $sales = $this->csvRows('sales', $manager);
        $purchases = $this->csvRows('purchases', $manager);

        $this->assertSame(['OTHER_CURRENCY_NOT_INCLUDED', 'EUR', '2'], array_slice($sales[count($sales) - 1], 0, 3));
        $this->assertSame(['OTHER_CURRENCY_NOT_INCLUDED', 'EUR', '1'], array_slice($purchases[count($purchases) - 1], 0, 3));
        $this->assertCount(4, $sales);
        $this->assertCount(3, $purchases);
    }

    public function test_the_invoice_summary_counts_only_issued_invoices_and_reports_storno_separately(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createInvoice($tenantId, '2026-12-10 09:00:00', 'Draft Buyer', 1000, 270, 1270, 'draft');
        $this->createInvoice($tenantId, '2026-12-10 09:00:00', 'Uncertain Buyer', 3000, 810, 3810, 'uncertain');
        $this->createInvoice($tenantId, '2026-12-10 09:00:00', 'Issued Buyer', 2000, 540, 2540);
        $this->createInvoice($tenantId, '2026-12-11 09:00:00', 'Issued Buyer', -2000, -540, -2540, 'issued', 'storno');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('reports.index', $this->reportQuery()))
            ->assertOk()
            ->assertJsonPath('invoices.count', 1)
            ->assertJsonPath('invoices.net_total', 2000)
            ->assertJsonPath('invoices.gross_total', 2540)
            ->assertJsonPath('invoices.storno_count', 1)
            ->assertJsonPath('invoices.storno_net_total', -2000);
    }

    public function test_documents_in_other_currencies_are_not_added_to_the_tenant_currency_totals(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->createSale($tenantId, $locationId, '2026-12-05 10:00:00', [self::LINE]);
        $this->createSale($tenantId, $locationId, '2026-12-05 11:00:00', [[...self::LINE, 'description' => 'Euro Coffee', 'gross_total' => 5000]], 'EUR');
        $this->createPurchase($tenantId, $locationId, 'Forint Supplier', '2026-12-06 08:00:00', 1000, 270, 1270);
        $this->createPurchase($tenantId, $locationId, 'Euro Supplier', '2026-12-06 09:00:00', 3000, 810, 3810, 'EUR');
        $this->createInvoice($tenantId, '2026-12-07 09:00:00', 'Forint Buyer', 1000, 270, 1270);
        $this->createInvoice($tenantId, '2026-12-07 10:00:00', 'Euro Buyer', 4000, 1080, 5080, 'issued', null, 'EUR');
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)->getJson(route('reports.index', $this->reportQuery()))->assertOk();

        $response->assertJsonPath('sales.gross_total', 1270)
            ->assertJsonPath('sales.other_currencies', ['EUR' => 1])
            ->assertJsonPath('sales.top_products.0.description', 'Coffee')
            ->assertJsonCount(1, 'sales.top_products')
            ->assertJsonPath('purchases.gross_total', 1270)
            ->assertJsonPath('purchases.other_currencies', ['EUR' => 1])
            ->assertJsonCount(1, 'purchases.rows')
            ->assertJsonPath('invoices.gross_total', 1270)
            ->assertJsonPath('invoices.other_currencies', ['EUR' => 1]);
    }

    public function test_a_tenant_without_the_reports_module_gets_403_on_the_page_and_the_export(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager, null);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('reports.index', $this->reportQuery()))->assertForbidden();
        $this->actingAs($manager)->get(route('reports.export', [...$this->reportQuery(), 'report' => 'sales']))->assertForbidden();
    }

    /**
     * @return list<list<string|null>>
     */
    private function csvRows(string $report, User $user): array
    {
        $csv = $this->actingAs($user)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => $report]))
            ->assertOk()
            ->streamedContent();

        return array_map(static fn (string $line): array => str_getcsv($line, ';', '"', ''), array_values(array_filter(explode("\n", trim(ltrim($csv, "\xEF\xBB\xBF"))))));
    }
}
