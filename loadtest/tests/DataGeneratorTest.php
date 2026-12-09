<?php

declare(strict_types=1);

namespace LoadTest\Tests;

use Illuminate\Support\Facades\DB;
use LoadTest\Data\Catalog;
use LoadTest\Data\DataGenerator;
use PHPUnit\Framework\Attributes\Test;

final class DataGeneratorTest extends LoadTestCase
{
    #[Test]
    public function it_generates_the_tenant_mix_with_contiguous_products(): void
    {
        $this->assertSame(
            ['large' => 1, 'medium' => 5, 'small' => 14],
            DB::table('lt_tenants')->groupBy('size')->orderBy('size')->selectRaw('size, COUNT(*) AS total')->pluck('total', 'size')->map(fn ($total): int => (int) $total)->all(),
        );

        $large = DB::table('lt_tenants')->where('id', 1)->first();
        $this->assertNotNull($large);
        $this->assertSame(500, (int) $large->product_count);
        $this->assertSame(4, (int) $large->registers);

        $product = DB::table('lt_products')->where('id', (int) $large->first_product_id + 41)->first();
        $this->assertNotNull($product);
        $this->assertSame(1, (int) $product->tenant_id);
        $this->assertSame(Catalog::barcode(1, 42), $product->barcode);
        $this->assertSame(Catalog::name(42), $product->name);

        $this->assertSame((int) DB::table('lt_products')->count(), (int) DB::table('lt_stock')->count());
    }

    #[Test]
    public function every_sale_has_consistent_items_totals_and_stock_movements(): void
    {
        $this->assertGreaterThan(0, DB::table('lt_sales')->count());

        $inconsistentSales = DB::table('lt_sales')
            ->leftJoin(
                DB::raw('(SELECT sale_id, COUNT(*) AS lines_count, SUM(line_total) AS lines_total FROM lt_sale_items GROUP BY sale_id) i'),
                'i.sale_id',
                '=',
                'lt_sales.id',
            )
            ->where(function ($query): void {
                $query->whereNull('i.sale_id')
                    ->orWhereColumn('i.lines_count', '<>', 'lt_sales.item_count')
                    ->orWhereColumn('i.lines_total', '<>', 'lt_sales.total');
            })
            ->count();

        $this->assertSame(0, $inconsistentSales);

        $foreignItems = DB::table('lt_sale_items')
            ->join('lt_products', 'lt_products.id', '=', 'lt_sale_items.product_id')
            ->whereColumn('lt_products.tenant_id', '<>', 'lt_sale_items.tenant_id')
            ->count();

        $this->assertSame(0, $foreignItems);

        $this->assertSame(
            (int) DB::table('lt_sale_items')->count(),
            (int) DB::table('lt_stock_movements')->where('type', Catalog::MOVEMENT_SALE)->count(),
        );
        $this->assertSame(
            (int) DB::table('lt_products')->count(),
            (int) DB::table('lt_stock_movements')->where('type', Catalog::MOVEMENT_OPENING)->count(),
        );
        $this->assertGreaterThan(0, DB::table('lt_stock_movements')->where('type', Catalog::MOVEMENT_RECEIPT)->count());

        $duplicateReceipts = DB::table('lt_sales')
            ->groupBy('tenant_id', 'register_no', 'receipt_no')
            ->havingRaw('COUNT(*) > 1')
            ->select('tenant_id')
            ->get()
            ->count();

        $this->assertSame(0, $duplicateReceipts);
    }

    #[Test]
    public function the_tenants_are_split_into_balanced_partitions_that_cover_everyone_once(): void
    {
        $partitions = (new DataGenerator(DB::connection()))->partitionTenants(3);

        $this->assertCount(3, $partitions);
        $all = array_merge(...$partitions);
        sort($all);
        $this->assertSame(range(1, 20), $all);

        $loads = array_map(
            fn (array $ids): int => (int) DB::table('lt_tenants')->whereIn('id', $ids)->sum('sales_per_day'),
            $partitions,
        );
        $this->assertSame((int) DB::table('lt_tenants')->max('sales_per_day'), max($loads));
    }

    #[Test]
    public function generating_in_partitions_in_any_order_gives_exactly_the_same_rows_and_ids(): void
    {
        $expected = $this->fingerprint();
        $this->assertGreaterThan(0, $expected['lt_sales']['rows']);

        $options = self::generationOptions();
        $generator = new DataGenerator(DB::connection());
        $quiet = function (string $phase, float $seconds): void {};

        $generator->prepare($options, $quiet);
        $partitions = $generator->partitionTenants(3);

        foreach (array_reverse($partitions) as $tenantIds) {
            $generator->generateDays($options, $tenantIds, $quiet);
        }

        $generator->finish($quiet);

        $this->assertSame($expected, $this->fingerprint());
    }

    /**
     * @return array<string, array{rows: int, checksum: string}>
     */
    private function fingerprint(): array
    {
        $columns = [
            'lt_sales' => 'id, tenant_id, register_no, receipt_no, item_count, total, vat_total, payment_method, created_at',
            'lt_sale_items' => 'id, tenant_id, sale_id, product_id, quantity, unit_price, line_total, vat_amount, vat_rate',
            'lt_stock_movements' => 'id, tenant_id, product_id, location_id, quantity, type, reference_id, created_at',
            'lt_registers' => 'tenant_id, register_no, last_receipt_no',
        ];

        $result = [];

        foreach ($columns as $table => $list) {
            $row = DB::selectOne("SELECT COUNT(*) AS rows_total, COALESCE(SUM(CRC32(CONCAT_WS('|', {$list}))), 0) AS checksum FROM {$table}");
            $result[$table] = ['rows' => (int) $row->rows_total, 'checksum' => (string) $row->checksum];
        }

        return $result;
    }

    #[Test]
    public function the_generate_command_refuses_to_run_outside_the_loadtest_environment(): void
    {
        $this->artisan('loadtest:generate', ['--tenants' => 1, '--days' => 1])
            ->expectsOutputToContain('Refusing to run')
            ->assertFailed();
    }
}
