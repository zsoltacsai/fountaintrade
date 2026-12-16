<?php

declare(strict_types=1);

namespace LoadTest\Tests;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LoadTest\Data\Catalog;
use PHPUnit\Framework\Attributes\Test;

final class EndpointsTest extends LoadTestCase
{
    #[Test]
    public function a_pos_sale_locks_and_decrements_stock_and_records_items_and_movements(): void
    {
        $first = $this->productOf(1, 1);
        $second = $this->productOf(1, 2);
        $lastReceipt = (int) DB::table('lt_registers')->where('tenant_id', 1)->where('register_no', 2)->value('last_receipt_no');

        $response = $this->postJson('/loadtest/sales', [
            'register_no' => 2,
            'payment_method' => 1,
            'items' => [
                ['product_id' => $first, 'quantity' => 2],
                ['product_id' => $second, 'quantity' => 1],
                ['product_id' => $first, 'quantity' => 1],
            ],
        ], $this->tenantHeader(1));

        $response->assertCreated()->assertJsonPath('receipt_no', $lastReceipt + 1);

        $saleId = (int) $response->json('id');

        $this->assertSame(Catalog::OPENING_STOCK - 3, (int) DB::table('lt_stock')->where('product_id', $first)->value('quantity'));
        $this->assertSame(Catalog::OPENING_STOCK - 1, (int) DB::table('lt_stock')->where('product_id', $second)->value('quantity'));
        $this->assertSame(2, DB::table('lt_sale_items')->where('sale_id', $saleId)->where('tenant_id', 1)->count());
        $this->assertSame(2, DB::table('lt_stock_movements')->where('reference_id', $saleId)->where('type', Catalog::MOVEMENT_SALE)->count());
        $this->assertSame(
            (int) DB::table('lt_sale_items')->where('sale_id', $saleId)->sum('line_total'),
            (int) $response->json('total'),
        );
    }

    #[Test]
    public function a_tenant_cannot_sell_or_find_the_products_of_another_tenant(): void
    {
        $foreign = $this->productOf(1, 5);

        $this->postJson('/loadtest/sales', [
            'register_no' => 1,
            'payment_method' => 1,
            'items' => [['product_id' => $foreign, 'quantity' => 1]],
        ], $this->tenantHeader(2))->assertUnprocessable();

        $this->assertSame(Catalog::OPENING_STOCK, (int) DB::table('lt_stock')->where('product_id', $foreign)->value('quantity'));

        $this->getJson('/loadtest/products/search?barcode='.Catalog::barcode(1, 5), $this->tenantHeader(2))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/loadtest/products/search?barcode='.Catalog::barcode(1, 5), $this->tenantHeader(1))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $foreign);
    }

    #[Test]
    public function requests_without_a_known_tenant_are_rejected(): void
    {
        $this->getJson('/loadtest/sales')->assertNotFound();
        $this->getJson('/loadtest/sales', $this->tenantHeader(999))->assertNotFound();
    }

    #[Test]
    public function search_list_and_reports_only_return_the_tenants_own_data(): void
    {
        $this->getJson('/loadtest/products/search?q=Mil', $this->tenantHeader(1))
            ->assertOk()
            ->assertJsonPath('data.0.name', fn (string $name): bool => str_starts_with($name, 'Milk'));

        $sales = $this->getJson('/loadtest/sales?page=1', $this->tenantHeader(1))->assertOk();
        $this->assertSame(
            DB::table('lt_sales')->where('tenant_id', 1)->orderByDesc('created_at')->orderByDesc('id')->value('id'),
            $sales->json('data.0.id'),
        );

        $daily = $this->getJson('/loadtest/reports/daily?date='.self::LAST_DAY, $this->tenantHeader(1))->assertOk();
        $this->assertSame(
            (int) DB::table('lt_sales')->where('tenant_id', 1)->whereDate('created_at', self::LAST_DAY)->sum('total'),
            (int) collect($daily->json('hours'))->sum('total'),
        );

        $monthly = $this->getJson('/loadtest/reports/monthly?month=2026-11', $this->tenantHeader(1))->assertOk();
        $this->assertSame(
            (int) DB::table('lt_sales')->where('tenant_id', 1)->count(),
            (int) collect($monthly->json('days'))->sum('sales'),
        );
        $this->assertNotEmpty($monthly->json('top_products'));
    }

    #[Test]
    public function a_feed_contains_exactly_the_tenants_products_in_every_format(): void
    {
        $expected = DB::table('lt_products')->where('tenant_id', 1)->count();
        $timeLimit = ini_get('max_execution_time');

        foreach (['csv', 'json', 'xml'] as $format) {
            $this->postJson('/loadtest/feeds/generate', ['format' => $format], $this->tenantHeader(1))
                ->assertOk()
                ->assertJsonPath('format', $format)
                ->assertJsonPath('products', $expected)
                ->assertJsonPath('compressed_bytes', fn (int $bytes): bool => $bytes > 0);
        }

        $this->assertNotSame(
            $this->postJson('/loadtest/feeds/generate', [], $this->tenantHeader(1))->json('checksum'),
            $this->postJson('/loadtest/feeds/generate', [], $this->tenantHeader(2))->json('checksum'),
        );
        $this->postJson('/loadtest/feeds/generate', ['format' => 'yaml'], $this->tenantHeader(1))->assertUnprocessable();
        $this->assertSame($timeLimit, ini_get('max_execution_time'));
    }

    #[Test]
    public function a_second_concurrent_feed_of_the_same_tenant_is_refused_but_other_tenants_are_served(): void
    {
        $held = Cache::lock('heavy-requests:tenant:1:0', 60);
        $this->assertTrue($held->get());

        $this->postJson('/loadtest/feeds/generate', [], $this->tenantHeader(1))
            ->assertStatus(429)
            ->assertHeader('Retry-After');
        $this->postJson('/loadtest/feeds/generate', [], $this->tenantHeader(2))->assertOk();

        $held->release();

        $this->postJson('/loadtest/feeds/generate', [], $this->tenantHeader(1))->assertOk();
    }

    #[Test]
    public function the_monthly_top_products_are_ranked_by_revenue_and_carry_their_names(): void
    {
        $expected = DB::table('lt_sale_items')
            ->join('lt_sales', fn ($join) => $join->on('lt_sales.id', '=', 'lt_sale_items.sale_id'))
            ->where('lt_sales.tenant_id', 1)
            ->where('lt_sales.created_at', '>=', '2026-11-01')
            ->where('lt_sales.created_at', '<', '2026-12-01')
            ->groupBy('lt_sale_items.product_id')
            ->orderByRaw('SUM(lt_sale_items.line_total) DESC, lt_sale_items.product_id')
            ->limit(10)
            ->selectRaw('lt_sale_items.product_id, SUM(lt_sale_items.line_total) AS revenue')
            ->get();

        $top = collect($this->getJson('/loadtest/reports/monthly?month=2026-11', $this->tenantHeader(1))->assertOk()->json('top_products'));

        $this->assertSame($expected->pluck('revenue')->map(fn ($value): int => (int) $value)->all(), $top->pluck('revenue')->map(fn ($value): int => (int) $value)->all());
        $this->assertSame(
            DB::table('lt_products')->where('tenant_id', 1)->whereIn('id', $top->pluck('product_id'))->orderBy('id')->pluck('name')->all(),
            $top->sortBy('product_id')->pluck('name')->values()->all(),
        );
    }

    #[Test]
    public function a_marketplace_sync_walks_the_tenants_products_in_batches_and_never_touches_another_tenant(): void
    {
        $total = DB::table('lt_products')->where('tenant_id', 1)->count();
        $foreignBefore = DB::table('lt_products')->where('tenant_id', 2)->max('updated_at');
        $synced = 0;
        $cursor = 0;

        do {
            $response = $this->postJson('/loadtest/marketplace/sync', ['batch' => 30, 'after' => $cursor, 'latency_ms' => 0], $this->tenantHeader(1))->assertOk();
            $synced += (int) $response->json('synced');
            $cursor = $response->json('next_cursor');
        } while ($cursor !== null);

        $this->assertSame($total, $synced);
        $this->assertSame($foreignBefore, DB::table('lt_products')->where('tenant_id', 2)->max('updated_at'));
        $this->postJson('/loadtest/marketplace/sync', ['batch' => 5000], $this->tenantHeader(1))->assertUnprocessable();
    }

    private function productOf(int $tenantId, int $sequence): int
    {
        return (int) DB::table('lt_tenants')->where('id', $tenantId)->value('first_product_id') + $sequence - 1;
    }
}
