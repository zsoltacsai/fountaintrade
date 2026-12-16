<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\RetentionPolicy;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Contracts\ManufacturingReportSource;
use FountainTrade\Manufacturing\Privacy\ExpiredCompletionAnonymizer;
use FountainTrade\Manufacturing\Support\TenantClock;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ReportTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['manufacturing.boms', 'manufacturing.orders', 'manufacturing.costing'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR');
        DB::table('catalog_products')->where('sku', 'FLOUR')->update(['purchase_price_net' => 100, 'price_currency' => 'HUF']);
        $this->activeBom();
        $this->receive('FLOUR', '40', [new StockLotQuantity('F-1', null, '40')]);
    }

    public function test_the_log_yield_and_consumption_reports_follow_a_completion_and_its_reversal(): void
    {
        $order = $this->releasedOrder('10');
        $completion = (int) $this->complete($order, ['good_quantity' => '4', 'scrap_quantity' => '1', 'lot_number' => 'B-1'])->assertCreated()->json('completion.id');

        $log = $this->report('log')->assertOk();
        $log->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.order', 'GY-000001')->assertJsonPath('rows.0.type', 'completion')->assertJsonPath('rows.0.good_quantity', '4.000')
            ->assertJsonPath('rows.0.scrap_quantity', '1.000')->assertJsonPath('rows.0.lot_number', 'B-1')->assertJsonPath('rows.0.product_sku', 'BREAD')->assertJsonPath('rows.0.total_cost', 1000);
        $this->report('yield')->assertOk()->assertJsonPath('rows.0.planned_quantity', '10.000')->assertJsonPath('rows.0.good_quantity', '4.000')->assertJsonPath('rows.0.scrap_quantity', '1.000')
            ->assertJsonPath('rows.0.scrap_rate_percent', '20.00')->assertJsonPath('rows.0.over_planned_quantity', '0.000');
        $this->report('consumption')->assertOk()->assertJsonPath('rows.0.product_sku', 'FLOUR')->assertJsonPath('rows.0.consumed_quantity', '10.000');

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$order, $completion]), ['operation_key' => 'reverse-0001', 'reason' => 'mistake'])->assertCreated();

        $this->report('log')->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('rows.1.type', 'reversal');
        $this->report('yield')->assertOk()->assertJsonPath('rows.0.good_quantity', '0.000')->assertJsonPath('rows.0.scrap_rate_percent', '0.00');
        $this->report('consumption')->assertOk()->assertJsonPath('rows.0.consumed_quantity', '0.000');
    }

    public function test_the_open_orders_report_shows_the_remaining_quantity_and_the_delay(): void
    {
        $order = $this->releasedOrder('10', '2020-01-01');
        $this->complete($order, ['good_quantity' => '3'])->assertCreated();

        $response = $this->report('open-orders')->assertOk();

        $response->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.status', 'partially_completed')->assertJsonPath('rows.0.remaining_quantity', '7.000')->assertJsonPath('rows.0.due_on', '2020-01-01');
        $this->assertGreaterThan(1000, $response->json('rows.0.days_overdue'));
    }

    public function test_the_cost_report_needs_the_costing_flag_and_the_cost_columns_vanish_without_it(): void
    {
        $order = $this->releasedOrder('10');
        $this->complete($order, ['good_quantity' => '5'])->assertCreated();

        $this->report('cost')->assertOk()->assertJsonPath('rows.0.material_cost', 1000)->assertJsonPath('rows.0.total_cost', 1000)->assertJsonPath('rows.0.unit_cost', '200.0000')->assertJsonPath('rows.0.cost_basis', 'estimated');

        $this->disableFeature('manufacturing.costing');
        $this->report('cost')->assertNotFound();
        $columns = $this->report('log')->assertOk()->json('columns');
        $this->assertNotContains('total_cost', $columns);
        $this->assertNotContains('unit_cost', $columns);
    }

    public function test_the_lot_trace_runs_forward_and_backward_and_skips_reversed_completions(): void
    {
        $first = $this->releasedOrder('10');
        $kept = (int) $this->complete($first, ['good_quantity' => '2', 'lot_number' => 'B-1'])->assertCreated()->json('completion.id');
        $undone = (int) $this->complete($first, ['good_quantity' => '3', 'lot_number' => 'B-2'])->assertCreated()->json('completion.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$first, $undone]), ['operation_key' => 'reverse-0002', 'reason' => 'mistake'])->assertCreated();

        $forward = $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'F-1', 'direction' => 'forward']))->assertOk();
        $forward->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.completion_id', $kept)->assertJsonPath('rows.0.related_kind', 'output')->assertJsonPath('rows.0.related_lot_number', 'B-1')
            ->assertJsonPath('rows.0.related_product_sku', 'BREAD')->assertJsonPath('rows.0.quantity', '4.000');

        $backward = $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'B-1', 'direction' => 'backward']))->assertOk();
        $backward->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.related_kind', 'consumption')->assertJsonPath('rows.0.related_lot_number', 'F-1')->assertJsonPath('rows.0.related_product_sku', 'FLOUR')->assertJsonPath('rows.0.related_quantity', '4.000');

        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'B-2', 'direction' => 'backward']))->assertOk()->assertJsonCount(0, 'rows');
        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => '  ']))->assertStatus(422)->assertJsonValidationErrors('lot');
    }

    public function test_the_trace_follows_several_production_steps_in_both_directions(): void
    {
        $this->createProduct($this->tenantId, 'MID', 'finished_good');
        $this->createProduct($this->tenantId, 'CAKE', 'finished_good');
        $this->activate('MID', 'FLOUR');
        $this->activate('CAKE', 'MID');
        $mid = $this->orderFor('MID', '4');
        $this->complete($mid, ['good_quantity' => '4', 'lot_number' => 'M-1'])->assertCreated();
        $cake = $this->orderFor('CAKE', '2');
        $this->complete($cake, ['good_quantity' => '2', 'lot_number' => 'K-1'])->assertCreated();

        $forward = $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'F-1']))->assertOk();
        $forward->assertJsonPath('truncated', false)->assertJsonCount(2, 'rows')->assertJsonPath('rows.0.depth', 1)->assertJsonPath('rows.0.related_lot_number', 'M-1')
            ->assertJsonPath('rows.1.depth', 2)->assertJsonPath('rows.1.lot_number', 'M-1')->assertJsonPath('rows.1.related_lot_number', 'K-1')->assertJsonPath('rows.1.related_product_sku', 'CAKE');

        $backward = $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'K-1', 'direction' => 'backward']))->assertOk();
        $backward->assertJsonCount(2, 'rows')->assertJsonPath('rows.0.related_lot_number', 'M-1')->assertJsonPath('rows.1.depth', 2)->assertJsonPath('rows.1.related_lot_number', 'F-1');
    }

    public function test_a_cyclic_lot_history_ends_instead_of_looping(): void
    {
        $order = $this->releasedOrder('10');
        $this->insertLinks($order, [['CY-1', ['CY-2']], ['CY-2', ['CY-1']]]);

        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'CY-1']))->assertOk()
            ->assertJsonCount(2, 'rows')->assertJsonPath('truncated', false);
    }

    public function test_the_trace_depth_is_limited_and_a_cut_trace_is_flagged(): void
    {
        $order = $this->releasedOrder('10');
        $links = [];

        foreach (range(0, 11) as $index) {
            $links[] = ['D'.$index, ['D'.($index + 1)]];
        }

        $this->insertLinks($order, $links);

        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'D0']))->assertOk()
            ->assertJsonCount(10, 'rows')->assertJsonPath('truncated', true)->assertJsonPath('rows.9.depth', 10);
        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'D5']))->assertOk()
            ->assertJsonCount(7, 'rows')->assertJsonPath('truncated', false);
    }

    public function test_a_trace_that_would_emit_too_many_rows_is_refused(): void
    {
        $order = $this->releasedOrder('10');
        $links = [];

        foreach (range(1, 5001) as $index) {
            $links[] = ['BIG', ['BIG-'.$index.'-a', 'BIG-'.$index.'-b']];
        }

        $this->insertLinks($order, $links);

        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'BIG']))->assertStatus(422)->assertJsonValidationErrors('report');
    }

    public function test_the_period_is_validated_and_the_reports_respect_permission_and_tenant(): void
    {
        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'log', 'from' => '2026-12-10', 'to' => '2026-12-01']))->assertStatus(422)->assertJsonValidationErrors('from');
        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'log', 'from' => '2024-01-01', 'to' => '2026-12-01']))->assertStatus(422)->assertJsonValidationErrors('from');
        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'log', 'from' => '2026-02-31']))->assertStatus(422)->assertJsonValidationErrors('from');
        $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => 'unknown']))->assertNotFound();

        $order = $this->releasedOrder('10');
        $this->complete($order, ['good_quantity' => '1'])->assertCreated();
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('manufacturing.reports.show', ['report' => 'log']))->assertForbidden();
        $this->actingAs($cashier)->get(route('manufacturing.reports.export', ['report' => 'log']))->assertForbidden();

        [$otherId, $other] = $this->tenantWithMember();
        $this->actAsTenant($otherId);
        $this->actingAs($other)->getJson(route('manufacturing.reports.show', ['report' => 'log']))->assertOk()->assertJsonCount(0, 'rows');
        $this->actingAs($other)->getJson(route('manufacturing.reports.show', ['report' => 'trace', 'lot' => 'F-1']))->assertOk()->assertJsonCount(0, 'rows');
        $this->actingAs($other);
        $this->assertSame([], $this->app->make(ManufacturingReportSource::class)->completions($this->app->make(TenantClock::class)->today()->subDays(5), $this->app->make(TenantClock::class)->today()));
    }

    public function test_the_csv_export_uses_semicolons_a_byte_order_mark_and_neutralizes_formulas(): void
    {
        $order = $this->releasedOrder('10');
        $this->complete($order, ['good_quantity' => '1', 'lot_number' => '=1+1'])->assertCreated();

        $csv = $this->actingAs($this->owner)->get(route('manufacturing.reports.export', ['report' => 'log']))->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFcompletion_id;order;type;", $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString(';=1+1', $csv);
    }

    public function test_the_default_report_period_and_the_day_bounds_follow_the_tenant_timezone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-01 23:30:00', 'UTC'));

        try {
            $order = $this->releasedOrder('10');
            $this->complete($order, ['good_quantity' => '5'])->assertCreated();

            $default = $this->report('log')->assertOk();
            $this->assertSame('2027-01-02', $default->json('to'));
            $this->assertCount(1, $default->json('rows'));

            $this->assertCount(0, $this->report('log', ['from' => '2027-01-01', 'to' => '2027-01-01'])->assertOk()->json('rows'));
            $this->assertCount(1, $this->report('log', ['from' => '2027-01-02', 'to' => '2027-01-02'])->assertOk()->json('rows'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_the_report_source_contract_hides_costs_without_the_flag_and_refuses_unauthorized_callers(): void
    {
        $order = $this->releasedOrder('10');
        $this->complete($order, ['good_quantity' => '5'])->assertCreated();
        $source = $this->app->make(ManufacturingReportSource::class);
        $today = $this->app->make(TenantClock::class)->today();
        $period = [$today->subDay(), $today];

        $this->actingAs($this->owner);
        $rows = $source->completions(...$period);
        $this->assertCount(1, $rows);
        $this->assertSame(1000, $rows[0]->totalCost);
        $this->assertSame('5.000', $rows[0]->goodQuantity);

        $this->disableFeature('manufacturing.costing');
        $this->assertNull($source->completions(...$period)[0]->totalCost);

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));
        $this->expectException(AuthorizationException::class);
        $source->completions(...$period);
    }

    public function test_the_completion_retention_rule_exists_and_the_anonymizer_clears_only_expired_recorder_data(): void
    {
        $order = $this->releasedOrder('10');
        $old = (int) $this->complete($order, ['good_quantity' => '1', 'reason' => 'old'])->assertCreated()->json('completion.id');
        $recent = (int) $this->complete($order, ['good_quantity' => '1'])->assertCreated()->json('completion.id');
        DB::table('manufacturing_completions')->where('id', $old)->update(['occurred_at' => '2010-01-01 10:00:00', 'reason' => 'free text']);
        DB::table('manufacturing_completions')->where('id', $recent)->update(['reason' => 'keep']);

        $rule = $this->app->make(RetentionPolicy::class)->rule(ExpiredCompletionAnonymizer::RULE_ID);
        $this->assertNotNull($rule);
        $this->assertTrue($rule->accountingException);
        $this->assertNotNull($this->app->make(RetentionPolicy::class)->rule('manufacturing.orders'));
        $this->assertContainsOnlyInstancesOf(ExpiredRecordAnonymizer::class, iterator_to_array($this->app->tagged(ExpiredRecordAnonymizer::TAG), false));

        $outcome = $this->app->make(ExpiredCompletionAnonymizer::class)->anonymizeBefore($this->tenantId, CarbonImmutable::parse('2020-01-01'));

        $this->assertSame(1, $outcome->anonymized);
        $this->assertNull(DB::table('manufacturing_completions')->where('id', $old)->value('actor_id'));
        $this->assertNull(DB::table('manufacturing_completions')->where('id', $old)->value('reason'));
        $this->assertSame('keep', DB::table('manufacturing_completions')->where('id', $recent)->value('reason'));
        $this->assertNotNull(DB::table('manufacturing_completions')->where('id', $recent)->value('actor_id'));
    }

    /**
     * @param  array<string, string>  $query
     * @return TestResponse<JsonResponse>
     */
    private function report(string $report, array $query = []): TestResponse
    {
        return $this->actingAs($this->owner)->getJson(route('manufacturing.reports.show', ['report' => $report] + $query));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function complete(int $orderId, array $payload): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $orderId), array_replace(['operation_key' => 'op-'.bin2hex(random_bytes(6))], $payload));
    }

    private function releasedOrder(string $quantity, ?string $due = null): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), array_filter(['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => $quantity, 'due_on' => $due]))->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    private function orderFor(string $sku, string $quantity): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => $sku, 'location_id' => $this->locationId, 'planned_quantity' => $quantity])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    private function activate(string $product, string $component): void
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload($product, ['output_quantity' => '1', 'valid_from' => '2026-01-01', 'lines' => [['component_sku' => $component, 'quantity' => '1']]]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
    }

    /**
     * @param  list<array{0: string, 1: list<string>}>  $links
     */
    private function insertLinks(int $orderId, array $links): void
    {
        $product = (int) DB::table('catalog_products')->where('sku', 'FLOUR')->value('id');
        $now = now();

        foreach (array_chunk($links, 250, true) as $chunk) {
            $rows = [];
            $keys = [];

            foreach ($chunk as $index => $link) {
                $key = 'link-'.str_pad((string) $index, 6, '0', STR_PAD_LEFT);
                $keys[$index] = $key;
                $rows[] = ['tenant_id' => $this->tenantId, 'order_id' => $orderId, 'sequence' => 1000 + $index, 'type' => 'completion', 'operation_key' => $key, 'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now];
            }

            DB::table('manufacturing_completions')->insert($rows);
            $completionIds = DB::table('manufacturing_completions')->whereIn('operation_key', array_values($keys))->pluck('id', 'operation_key')->all();
            $lines = [];

            foreach ($chunk as $index => $link) {
                $completionId = $completionIds[$keys[$index]];
                $lines[] = ['tenant_id' => $this->tenantId, 'completion_id' => $completionId, 'kind' => 'consumption', 'product_id' => $product, 'quantity' => '-1.000', 'stock_movement_id' => 1, 'created_at' => $now, 'updated_at' => $now];

                foreach ($link[1] as $output) {
                    $lines[] = ['tenant_id' => $this->tenantId, 'completion_id' => $completionId, 'kind' => 'output', 'product_id' => $product, 'quantity' => '1.000', 'stock_movement_id' => 1, 'created_at' => $now, 'updated_at' => $now];
                }
            }

            DB::table('manufacturing_completion_lines')->insert($lines);
            $byCompletion = [];

            foreach (DB::table('manufacturing_completion_lines')->whereIn('completion_id', array_values($completionIds))->orderBy('id')->get(['id', 'completion_id']) as $line) {
                $byCompletion[$line->completion_id][] = $line->id;
            }

            $lots = [];

            foreach ($chunk as $index => $link) {
                $lineIds = $byCompletion[$completionIds[$keys[$index]]];
                $lots[] = ['tenant_id' => $this->tenantId, 'completion_line_id' => $lineIds[0], 'lot_number' => $link[0], 'quantity' => '-1.000'];

                foreach ($link[1] as $position => $output) {
                    $lots[] = ['tenant_id' => $this->tenantId, 'completion_line_id' => $lineIds[$position + 1], 'lot_number' => $output, 'quantity' => '1.000'];
                }
            }

            DB::table('manufacturing_completion_line_lots')->insert($lots);
            unset($rows, $lines, $lots, $byCompletion, $completionIds);
        }
    }

    private function activeBom(): void
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['output_quantity' => '1', 'valid_from' => '2026-01-01', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '2']]]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function receive(string $sku, string $quantity, array $lots = []): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: (int) DB::table('catalog_products')->where('sku', $sku)->value('id'),
            quantity: $quantity,
            reason: StockMovementReason::Receipt,
            lots: $lots,
        ));
    }
}
