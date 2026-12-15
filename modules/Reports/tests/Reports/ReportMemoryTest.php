<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Reports;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Reports\ReportPeriod;
use FountainTrade\Reports\Reports\ReportService;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReportMemoryTest extends TestCase
{
    private const int SALES = 50000;

    private const int PRODUCTS = 1500;

    private const int MEMORY_CEILING_BYTES = 24 * 1024 * 1024;

    use InteractsWithReportTenants;
    use RefreshDatabase;

    public function test_the_sales_report_of_a_large_tenant_stays_within_a_small_memory_ceiling(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);

        $this->seedBusyMonth($tenantId, $locationId);
        $this->actAsTenant($tenantId);

        $period = ReportPeriod::fromInput('2026-12-01', '2026-12-31', 'UTC');
        $reports = $this->app->make(ReportService::class);

        DB::connection()->disableQueryLog();
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $report = $reports->sales($period, 'HUF');

        $growth = memory_get_peak_usage() - $before;

        $this->assertLessThan(self::MEMORY_CEILING_BYTES, $growth, sprintf('The sales report used %.1f MB.', $growth / 1048576));
        $this->assertSame(self::SALES, $report->count);
        $this->assertCount(31, $report->daily);
        $this->assertCount(10, $report->topProducts);

        $expected = DB::table('pos_sales')->where('tenant_id', $tenantId)->selectRaw('SUM(net_total) AS net, SUM(vat_total) AS vat, SUM(gross_total) AS gross')->first();

        $this->assertSame((int) $expected?->net, $report->netTotal);
        $this->assertSame((int) $expected?->vat, $report->vatTotal);
        $this->assertSame((int) $expected?->gross, $report->grossTotal);

        $best = DB::table('pos_sale_lines')
            ->where('tenant_id', $tenantId)
            ->selectRaw('description, SUM(gross_total) AS gross')
            ->groupBy('description')
            ->orderByDesc('gross')
            ->orderByDesc('description')
            ->first();

        $this->assertSame($best?->description, $report->topProducts[0]->description);
        $this->assertSame((int) $best?->gross, $report->topProducts[0]->grossTotal);
    }

    private function seedBusyMonth(int $tenantId, int $locationId): void
    {
        mt_srand(2026);
        $firstId = (int) DB::table('pos_sales')->max('id');

        for ($offset = 0; $offset < self::SALES; $offset += 2000) {
            $rows = [];

            for ($index = $offset; $index < min($offset + 2000, self::SALES); $index++) {
                $moment = sprintf('2026-12-%02d %02d:%02d:%02d', ($index % 31) + 1, mt_rand(8, 21), mt_rand(0, 59), mt_rand(0, 59));
                $rows[] = [
                    'tenant_id' => $tenantId,
                    'location_id' => $locationId,
                    'customer_id' => null,
                    'currency_code' => 'HUF',
                    'payment_method' => 'cash',
                    'net_total' => 3000,
                    'vat_total' => 810,
                    'gross_total' => 3810,
                    'paid_total' => 3810,
                    'change_total' => 0,
                    'note' => null,
                    'actor_id' => null,
                    'completed_at' => $moment,
                    'created_at' => $moment,
                    'updated_at' => $moment,
                ];
            }

            DB::table('pos_sales')->insert($rows);
        }

        $saleIds = DB::table('pos_sales')->where('tenant_id', $tenantId)->where('id', '>', $firstId)->orderBy('id')->pluck('id')->all();
        $lines = [];

        foreach ($saleIds as $saleId) {
            for ($line = 0; $line < 3; $line++) {
                $gross = 1270 * mt_rand(1, 4);
                $lines[] = [
                    'tenant_id' => $tenantId,
                    'sale_id' => $saleId,
                    'product_id' => null,
                    'description' => sprintf('Product %04d', mt_rand(1, self::PRODUCTS)),
                    'quantity' => mt_rand(1, 5).'.'.sprintf('%03d', mt_rand(0, 999)),
                    'unit_price_net' => 1000,
                    'vat_rate_basis_points' => 2700,
                    'net_total' => 1000,
                    'vat_total' => 270,
                    'gross_total' => $gross,
                    'created_at' => '2026-12-15 12:00:00',
                    'updated_at' => '2026-12-15 12:00:00',
                ];

                if (count($lines) === 2000) {
                    DB::table('pos_sale_lines')->insert($lines);
                    $lines = [];
                }
            }
        }

        if ($lines !== []) {
            DB::table('pos_sale_lines')->insert($lines);
        }
    }
}
