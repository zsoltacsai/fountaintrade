<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Reports;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Reports\ReportPeriod;
use FountainTrade\Reports\Reports\ReportService;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use FountainTrade\Reports\Tests\Support\LegacyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ReportAggregationParityTest extends TestCase
{
    use InteractsWithReportTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        foreach ([1, 7, 42, 2026, 90210] as $seed) {
            yield 'seed '.$seed => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_sales_report_matches_the_legacy_calculation_on_random_data(int $seed): void
    {
        mt_srand($seed);
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($otherTenantId);

        $this->seedRandomSales($tenantId, $locationId, 160);
        $this->seedRandomSales($otherTenantId, $otherLocationId, 40);
        $this->actAsTenant($tenantId);

        $period = ReportPeriod::fromInput('2026-12-01', '2026-12-10', 'UTC');

        $expected = $this->legacy()->sales($period);
        $actual = $this->reports()->sales($period, 'HUF');

        $this->assertGreaterThan(0, $expected->count);
        $this->assertSame($this->encode($expected), $this->encode($actual));
    }

    public function test_top_products_match_when_more_candidates_exist_than_the_pruning_buffer(): void
    {
        mt_srand(11);
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $saleId = $this->insertSale($tenantId, $locationId, '2026-12-03 10:00:00', 0, 0, 0);
        $lines = [];

        for ($index = 0; $index < 1300; $index++) {
            $gross = 100 + mt_rand(0, 12);
            $lines[] = $this->lineRow($tenantId, $saleId, sprintf('Item %04d', mt_rand(0, 1299)), (string) mt_rand(1, 9).'.'.sprintf('%03d', mt_rand(0, 999)), $gross - 20, $gross);
        }

        DB::table('pos_sale_lines')->insert($lines);
        $this->actAsTenant($tenantId);

        $period = ReportPeriod::fromInput('2026-12-01', '2026-12-10', 'UTC');

        $expected = $this->legacy()->sales($period);
        $actual = $this->reports()->sales($period, 'HUF');

        $this->assertCount(10, $actual->topProducts);
        $this->assertSame($this->encode($expected), $this->encode($actual));
    }

    public function test_descriptions_that_differ_only_in_case_accent_or_padding_stay_separate_products(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $names = ['Coffee', 'coffee', 'COFFEE', 'Café', 'Cafe', 'Coffee ', ' Coffee', 'Ärpád', 'Arpad'];
        $lines = [];

        foreach ($names as $index => $name) {
            $saleId = $this->insertSale($tenantId, $locationId, '2026-12-02 09:00:00', 100, 27, 127);
            $lines[] = $this->lineRow($tenantId, $saleId, $name, '1.500', 100, 127 + $index);
        }

        DB::table('pos_sale_lines')->insert($lines);
        $this->actAsTenant($tenantId);

        $period = ReportPeriod::fromInput('2026-12-01', '2026-12-31', 'UTC');
        $actual = $this->reports()->sales($period, 'HUF');

        $this->assertCount(count($names), $actual->topProducts);
        $this->assertSame($this->encode($this->legacy()->sales($period)), $this->encode($actual));
    }

    public function test_period_edges_are_inclusive_to_the_second(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);

        foreach (['2026-11-30 23:59:59', '2026-12-01 00:00:00', '2026-12-05 12:00:00', '2026-12-10 23:59:59', '2026-12-11 00:00:00'] as $moment) {
            $saleId = $this->insertSale($tenantId, $locationId, $moment, 100, 27, 127);
            DB::table('pos_sale_lines')->insert($this->lineRow($tenantId, $saleId, 'Edge', '1.000', 100, 127));
        }

        $this->actAsTenant($tenantId);

        $period = ReportPeriod::fromInput('2026-12-01', '2026-12-10', 'UTC');
        $actual = $this->reports()->sales($period, 'HUF');

        $this->assertSame(3, $actual->count);
        $this->assertSame(['2026-12-01', '2026-12-05', '2026-12-10'], array_map(static fn ($row): string => $row->date, $actual->daily));
        $this->assertSame($this->encode($this->legacy()->sales($period)), $this->encode($actual));
    }

    public function test_an_empty_period_matches_the_legacy_calculation(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $period = ReportPeriod::fromInput('2026-12-01', '2026-12-10', 'UTC');

        $this->assertSame($this->encode($this->legacy()->sales($period)), $this->encode($this->reports()->sales($period, 'HUF')));
        $this->assertSame($this->encode($this->legacy()->invoices($period)), $this->encode($this->reports()->invoices($period, 'HUF')));
        $this->assertSame($this->encode($this->legacy()->purchases($period)), $this->encode($this->reports()->purchases($period, 'HUF')));
    }

    #[DataProvider('seeds')]
    public function test_purchases_and_invoices_reports_match_the_legacy_calculation(int $seed): void
    {
        mt_srand($seed);
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($otherTenantId);

        foreach ([[$tenantId, $locationId, 60], [$otherTenantId, $otherLocationId, 20]] as [$tenant, $location, $amount]) {
            for ($index = 0; $index < $amount; $index++) {
                $moment = sprintf('2026-%02d-%02d %02d:%02d:%02d', mt_rand(11, 12), mt_rand(1, 28), mt_rand(0, 23), mt_rand(0, 59), mt_rand(0, 59));
                $net = mt_rand(100, 90000);
                $vat = intdiv($net * 27, 100);
                $this->createPurchase($tenant, $location, mt_rand(0, 4) === 0 ? 'Supplier' : 'Supplier '.mt_rand(1, 5), $moment, $net, $vat, $net + $vat);
                $this->createInvoice($tenant, $moment, 'Buyer '.mt_rand(1, 9), $net, $vat, $net + $vat);
            }
        }

        $this->actAsTenant($tenantId);

        $period = ReportPeriod::fromInput('2026-12-01', '2026-12-10', 'UTC');

        $this->assertGreaterThan(0, $this->legacy()->purchases($period)->count);
        $this->assertGreaterThan(0, $this->legacy()->invoices($period)->count);
        $this->assertSame($this->encode($this->legacy()->purchases($period)), $this->encode($this->reports()->purchases($period, 'HUF')));
        $this->assertSame($this->encode($this->legacy()->invoices($period)), $this->encode($this->reports()->invoices($period, 'HUF')));
    }

    public function test_stock_report_matches_the_legacy_calculation(): void
    {
        mt_srand(5);
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locations = [$this->createLocation($tenantId, 'Back room'), $this->createLocation($tenantId, 'Front shop'), $this->createLocation($tenantId, 'Annex')];

        for ($index = 0; $index < 40; $index++) {
            $productId = $this->createProduct($tenantId, 'SKU-'.$index, 'Product '.mt_rand(0, 25));

            foreach ($locations as $location) {
                if (mt_rand(0, 2) > 0) {
                    $this->createStockLevel($tenantId, $location, $productId, mt_rand(0, 500).'.'.sprintf('%03d', mt_rand(0, 999)));
                }
            }
        }

        $this->actAsTenant($tenantId);

        $this->assertNotEmpty($this->legacy()->stock());
        $this->assertSame($this->encode($this->legacy()->stock()), $this->encode($this->reports()->stock()));
    }

    private function reports(): ReportService
    {
        return $this->app->make(ReportService::class);
    }

    private function legacy(): LegacyReportService
    {
        return $this->app->make(LegacyReportService::class);
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function seedRandomSales(int $tenantId, int $locationId, int $sales): void
    {
        $descriptions = ['Coffee', 'coffee', 'Tea', 'Tea ', 'Café', 'Cafe', 'Bread', 'Milk 1l', 'Milk 1L', 'Ärpád', 'Arpad', 'Žemle', 'Zemle', '0001', 'Bio ŐSZ'];
        $grosses = [127, 254, 635, 1270, 1270, 2540, 127];

        for ($index = 0; $index < $sales; $index++) {
            $moment = sprintf('2026-%02d-%02d %02d:%02d:%02d', mt_rand(11, 12), mt_rand(1, 28), mt_rand(0, 23), mt_rand(0, 59), mt_rand(0, 59));
            $lines = [];
            $net = 0;
            $vat = 0;
            $gross = 0;

            for ($line = 0, $count = mt_rand(1, 5); $line < $count; $line++) {
                $lineGross = $grosses[array_rand($grosses)] + mt_rand(0, 1) * mt_rand(0, 3);
                $lineVat = intdiv($lineGross * 27, 127);
                $net += $lineGross - $lineVat;
                $vat += $lineVat;
                $gross += $lineGross;
                $lines[] = [$descriptions[array_rand($descriptions)], mt_rand(1, 9).'.'.sprintf('%03d', mt_rand(0, 999)), $lineGross - $lineVat, $lineGross];
            }

            $saleId = $this->insertSale($tenantId, $locationId, $moment, $net, $vat, $gross);

            foreach ($lines as [$description, $quantity, $lineNet, $lineGross]) {
                DB::table('pos_sale_lines')->insert($this->lineRow($tenantId, $saleId, $description, $quantity, $lineNet, $lineGross));
            }
        }
    }

    private function insertSale(int $tenantId, int $locationId, string $completedAt, int $net, int $vat, int $gross): int
    {
        return (int) DB::table('pos_sales')->insertGetId($this->saleRow($tenantId, $locationId, $completedAt, $net, $vat, $gross));
    }

    /**
     * @return array<string, mixed>
     */
    private function saleRow(int $tenantId, int $locationId, string $completedAt, int $net, int $vat, int $gross): array
    {
        return [
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'customer_id' => null,
            'currency_code' => 'HUF',
            'payment_method' => 'cash',
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $gross,
            'paid_total' => $gross,
            'change_total' => 0,
            'note' => null,
            'actor_id' => null,
            'completed_at' => $completedAt,
            'created_at' => $completedAt,
            'updated_at' => $completedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lineRow(int $tenantId, int $saleId, string $description, string $quantity, int $net, int $gross): array
    {
        return [
            'tenant_id' => $tenantId,
            'sale_id' => $saleId,
            'product_id' => null,
            'description' => $description,
            'quantity' => $quantity,
            'unit_price_net' => $net,
            'vat_rate_basis_points' => 2700,
            'net_total' => $net,
            'vat_total' => $gross - $net,
            'gross_total' => $gross,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
