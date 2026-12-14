<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Orders\AssemblyService;
use FountainTrade\Manufacturing\Orders\CompletionInput;
use FountainTrade\Manufacturing\Orders\CompletionWriter;
use FountainTrade\Manufacturing\Orders\OrderInput;
use FountainTrade\Manufacturing\Orders\ProductionOrderWriter;
use FountainTrade\Manufacturing\Settings\ManufacturingMode;
use FountainTrade\Manufacturing\Settings\ManufacturingSettingsData;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\TestCase;

final class CompletionTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('manufacturing.boms');
        $this->enableFeature('manufacturing.orders');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR');
        $this->createProduct($this->tenantId, 'YEAST');
        $this->activeBom();
    }

    public function test_a_full_completion_consumes_the_components_and_receives_the_product_in_one_go(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $response = $this->complete($id, ['good_quantity' => '10'])->assertCreated();

        $response->assertJsonPath('order.status', 'closed')->assertJsonPath('order.completed_quantity', '10.000')
            ->assertJsonPath('completion.sequence', 1)
            ->assertJsonPath('completion.lines.0.quantity', '-2.750')
            ->assertJsonPath('completion.lines.2.kind', 'output');
        $this->assertSame('1.250', $this->stock('FLOUR'));
        $this->assertSame('0.965', $this->stock('YEAST'));
        $this->assertSame('10.000', $this->stock('BREAD'));
        $this->assertSame('2.750', DB::table('manufacturing_order_components')->where('order_id', $id)->orderBy('line_no')->value('consumed_quantity'));
        $movement = DB::table('inventory_stock_movements')->where('reason', 'production_output')->first();
        $this->assertSame('manufacturing.completion', $movement->source_type);
        $this->assertSame((int) $response->json('completion.id'), (int) $movement->source_id);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.completion.created')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.order.closed')->count());
    }

    public function test_partial_completions_prorate_the_consumption_and_the_last_one_closes_the_order(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $first = $this->complete($id, ['good_quantity' => '4'])->assertCreated();
        $first->assertJsonPath('order.status', 'partially_completed')->assertJsonPath('completion.lines.0.quantity', '-1.100')->assertJsonPath('completion.lines.1.quantity', '-0.014');
        $second = $this->complete($id, ['good_quantity' => '6'])->assertCreated();

        $second->assertJsonPath('order.status', 'closed')->assertJsonPath('completion.sequence', 2)->assertJsonPath('completion.lines.0.quantity', '-1.650');
        $this->assertSame('2.750', DB::table('manufacturing_order_components')->where('order_id', $id)->orderBy('line_no')->value('consumed_quantity'));
        $this->assertSame('0.035', DB::table('manufacturing_order_components')->where('order_id', $id)->orderByDesc('line_no')->value('consumed_quantity'));
        $this->complete($id, ['good_quantity' => '1'])->assertJsonValidationErrors('bom');
    }

    public function test_scrap_consumes_material_without_receiving_a_product(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $this->complete($id, ['scrap_quantity' => '2'])->assertCreated()->assertJsonPath('order.status', 'in_progress')->assertJsonPath('order.scrapped_quantity', '2.000');

        $this->assertNull($this->level('BREAD'));
        $this->assertSame('3.450', $this->stock('FLOUR'));
        $this->assertSame(1, DB::table('manufacturing_completions')->count());
        $this->assertSame(2, DB::table('manufacturing_completion_lines')->count());
    }

    public function test_an_insufficient_stock_rolls_everything_back_and_lists_the_components(): void
    {
        $this->receive('FLOUR', '1');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $message = (string) $this->complete($id, ['good_quantity' => '10'])->assertJsonValidationErrors('components')->json('errors.components.0');
        $this->assertStringContainsString('FLOUR: ', $message);
        $this->assertDoesNotMatchRegularExpression('/\b\d+: /', $message);

        $this->assertSame(0, DB::table('manufacturing_completions')->count());
        $this->assertSame('1.000', $this->stock('FLOUR'));
        $this->assertNull($this->level('BREAD'));
        $this->assertSame('released', DB::table('manufacturing_orders')->where('id', $id)->value('status'));
        $this->assertSame('0.000', DB::table('manufacturing_orders')->where('id', $id)->value('completed_quantity'));
    }

    public function test_an_expired_lot_is_not_consumed_and_nothing_is_written(): void
    {
        $this->receive('FLOUR', '3', [new StockLotQuantity('OLD', '2026-12-31', '3')]);
        $this->receive('FLOUR', '1', [new StockLotQuantity('NEW', '2027-12-31', '1')]);
        $this->receive('YEAST', '1');
        DB::table('inventory_stock_lots')->where('lot_number', 'OLD')->update(['expires_on' => '2020-01-01']);
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '10'])->assertJsonValidationErrors('components');

        $this->assertSame(0, DB::table('manufacturing_completions')->count());
        $this->assertSame('4.000', $this->stock('FLOUR'));
        $this->assertSame('1.000', $this->stock('YEAST'));
    }

    public function test_the_lots_are_taken_first_expiring_first_and_the_output_lot_is_recorded(): void
    {
        $this->receive('FLOUR', '2', [new StockLotQuantity('L2', '2027-06-01', '2')]);
        $this->receive('FLOUR', '2', [new StockLotQuantity('L1', '2026-12-20', '2')]);
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $response = $this->complete($id, ['good_quantity' => '10', 'lot_number' => 'B-1', 'expires_on' => '2026-12-30'])->assertCreated();

        $response->assertJsonPath('completion.lines.0.lots.0.lot_number', 'L1')->assertJsonPath('completion.lines.0.lots.0.quantity', '-2.000')
            ->assertJsonPath('completion.lines.0.lots.1.lot_number', 'L2')->assertJsonPath('completion.lines.0.lots.1.quantity', '-0.750')
            ->assertJsonPath('completion.lines.2.lots.0.lot_number', 'B-1')->assertJsonPath('completion.lot_number', 'B-1');
        $this->assertSame(1, DB::table('inventory_stock_lots')->where('lot_number', 'B-1')->where('expires_on', '2026-12-30')->count());
    }

    public function test_over_completion_is_refused_unless_the_tolerance_allows_it(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '10,5'])->assertJsonValidationErrors('good_quantity');

        $this->actingAs($this->owner);
        $this->app->make(SettingsStore::class)->update(new ManufacturingSettingsData(ManufacturingMode::Simple, null, 1_000), null);
        $this->complete($id, ['good_quantity' => '10,5'])->assertCreated()->assertJsonPath('order.status', 'closed');
        $this->assertSame('2.888', $this->consumed($id));
    }

    public function test_a_unique_key_violation_from_a_concurrent_request_becomes_a_validation_error_and_books_nothing(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        Completion::creating(static function (): never {
            throw new UniqueConstraintViolationException('mariadb', 'insert into manufacturing_completions', [], new PDOException('duplicate'));
        });

        $this->complete($id, ['good_quantity' => '4', 'operation_key' => 'key-race-0001'])->assertStatus(422)->assertJsonValidationErrors('operation_key');

        $this->assertSame(0, DB::table('manufacturing_completions')->count());
        $this->assertSame('4.000', $this->stock('FLOUR'));
        $this->assertNull($this->level('BREAD'));
        Completion::flushEventListeners();
    }

    public function test_a_repeated_operation_key_returns_the_first_result_without_booking_twice(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $first = $this->complete($id, ['good_quantity' => '4', 'operation_key' => 'key-one-0001'])->assertCreated();
        $second = $this->complete($id, ['good_quantity' => '4', 'operation_key' => 'key-one-0001'])->assertOk();

        $this->assertSame($first->json('completion.id'), $second->json('completion.id'));
        $this->assertSame(1, DB::table('manufacturing_completions')->count());
        $this->assertSame('4.000', $this->stock('BREAD'));

        $other = $this->releasedOrder();
        $this->complete($other, ['good_quantity' => '1', 'operation_key' => 'key-one-0001'])->assertJsonValidationErrors('operation_key');
        $this->complete($id, ['good_quantity' => '1', 'operation_key' => 'x'])->assertJsonValidationErrors('operation_key');
        $this->complete($id, ['good_quantity' => '0', 'operation_key' => 'key-two-0002'])->assertJsonValidationErrors('good_quantity');
    }

    public function test_start_and_close_with_shortfall_are_idempotent_and_need_a_reason(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.close', $id), ['reason' => 'No'])->assertJsonValidationErrors('bom');

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.start', $id))->assertOk()->assertJsonPath('order.status', 'in_progress');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.start', $id))->assertOk();
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.order.started')->count());
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.cancel', $id), ['reason' => 'x'])->assertJsonValidationErrors('bom');

        $this->complete($id, ['good_quantity' => '4'])->assertCreated();
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.close', $id), ['reason' => ' '])->assertJsonValidationErrors('reason');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.close', $id), ['reason' => 'Out of flour'])->assertOk()->assertJsonPath('order.status', 'closed')->assertJsonPath('order.close_reason', 'Out of flour');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.close', $id), ['reason' => 'Again'])->assertOk()->assertJsonPath('order.close_reason', 'Out of flour');
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.order.closed')->count());
    }

    public function test_completion_needs_the_complete_permission_and_a_released_order(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);
        $accountant = $this->addMember($this->tenantId, SystemRole::Accountant);
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $planned = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10'])->json('order.id');
        $id = $this->releasedOrder();
        $payload = ['operation_key' => 'perm-key-0001', 'good_quantity' => '1'];

        $this->actingAs($accountant)->postJson(route('manufacturing.orders.complete', $id), $payload)->assertForbidden();
        $this->actingAs($cashier)->postJson(route('manufacturing.orders.complete', $id), $payload)->assertForbidden();
        $this->actingAs($accountant)->postJson(route('manufacturing.orders.start', $id))->assertForbidden();
        $this->actingAs($accountant)->postJson(route('manufacturing.orders.close', $id), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($manager)->postJson(route('manufacturing.orders.complete', $id), $payload)->assertCreated();
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $planned), ['operation_key' => 'perm-key-0002', 'good_quantity' => '1'])->assertJsonValidationErrors('bom');
    }

    public function test_the_simple_assembly_creates_releases_completes_and_closes_in_one_request(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $payload = ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10', 'operation_key' => 'assemble-0001', 'lot_number' => 'A-1'];

        $first = $this->actingAs($this->owner)->postJson(route('manufacturing.orders.assemble'), $payload)->assertCreated();
        $second = $this->actingAs($this->owner)->postJson(route('manufacturing.orders.assemble'), $payload)->assertCreated();

        $first->assertJsonPath('order.status', 'closed')->assertJsonPath('order.completed_quantity', '10.000');
        $this->assertSame($first->json('order.id'), $second->json('order.id'));
        $this->assertSame(1, DB::table('manufacturing_orders')->count());
        $this->assertSame('10.000', $this->stock('BREAD'));
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.assemble'), array_replace($payload, ['planned_quantity' => '5']))->assertStatus(422)->assertJsonValidationErrors('operation_key');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.assemble'), array_replace($payload, ['operation_key' => 'assemble-0002', 'planned_quantity' => '100']))->assertJsonValidationErrors('components');
        $this->assertSame(1, DB::table('manufacturing_orders')->count());
        $this->actingAs($this->owner)->getJson(route('manufacturing.orders.assemble.create'))->assertOk()->assertJsonCount(1, 'locations');
    }

    public function test_a_reused_operation_key_with_other_content_or_type_is_rejected(): void
    {
        $this->receive('FLOUR', '8');
        $this->receive('YEAST', '2');
        $id = $this->releasedOrder();

        $first = $this->complete($id, ['good_quantity' => '2', 'operation_key' => 'key-same-0001'])->assertCreated();
        $this->complete($id, ['good_quantity' => '3', 'operation_key' => 'key-same-0001'])->assertStatus(422)->assertJsonValidationErrors('operation_key');
        $this->complete($id, ['good_quantity' => '2', 'scrap_quantity' => '1', 'operation_key' => 'key-same-0001'])->assertStatus(422)->assertJsonValidationErrors('operation_key');

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$id, $first->json('completion.id')]), ['operation_key' => 'key-rev-00001', 'reason' => 'Wrong batch'])->assertCreated();
        $this->complete($id, ['good_quantity' => '2', 'operation_key' => 'key-rev-00001'])->assertStatus(422)->assertJsonValidationErrors('operation_key');
        $this->assertSame(2, DB::table('manufacturing_completions')->count());
    }

    public function test_every_field_of_a_completion_request_is_part_of_the_replay_check(): void
    {
        $this->receive('FLOUR', '8');
        $this->receive('YEAST', '2');
        $id = $this->releasedOrder();
        $base = ['good_quantity' => '2', 'lot_number' => 'L-1', 'expires_on' => '2030-01-01', 'operation_key' => 'key-fields-0001', 'by_products' => [['sku' => 'YEAST', 'quantity' => '1']], 'substitutions' => [['component_sku' => 'FLOUR', 'substitute_sku' => 'YEAST']]];
        $first = $this->complete($id, array_replace($base, ['by_products' => [], 'substitutions' => []]))->assertCreated();

        $this->complete($id, array_replace($base, ['by_products' => [], 'substitutions' => []]))->assertOk()->assertJsonPath('completion.id', $first->json('completion.id'));

        foreach (['expires_on' => '2031-01-01', 'lot_number' => 'L-2', 'by_products' => $base['by_products'], 'substitutions' => $base['substitutions']] as $field => $value) {
            $this->complete($id, array_replace($base, ['by_products' => [], 'substitutions' => [], $field => $value]))->assertStatus(422)->assertJsonValidationErrors('operation_key');
        }

        $this->assertSame(1, DB::table('manufacturing_completions')->count());
    }

    public function test_a_legacy_completion_without_a_fingerprint_is_still_compared_by_its_fields(): void
    {
        $this->receive('FLOUR', '8');
        $this->receive('YEAST', '2');
        $id = $this->releasedOrder();
        $payload = ['good_quantity' => '2', 'expires_on' => '2030-01-01', 'lot_number' => 'L-1', 'operation_key' => 'key-legacy-0001'];
        $this->complete($id, $payload)->assertCreated();
        DB::table('manufacturing_completions')->update(['request_fingerprint' => null]);

        $this->complete($id, $payload)->assertOk();
        $this->complete($id, array_replace($payload, ['expires_on' => '2031-01-01']))->assertStatus(422)->assertJsonValidationErrors('operation_key');
    }

    public function test_every_field_of_an_assembly_request_is_part_of_the_replay_check(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $otherLocation = $this->createLocation($this->tenantId);
        $payload = ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10', 'operation_key' => 'assemble-fields-1', 'lot_number' => 'A-1', 'expires_on' => '2030-01-01', 'note' => 'First'];
        $first = $this->actingAs($this->owner)->postJson(route('manufacturing.orders.assemble'), $payload)->assertCreated();

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.assemble'), $payload)->assertCreated()->assertJsonPath('order.id', $first->json('order.id'));

        foreach (['expires_on' => '2031-01-01', 'location_id' => $otherLocation, 'note' => 'Other', 'lot_number' => 'A-2', 'planned_quantity' => '5'] as $field => $value) {
            $this->actingAs($this->owner)->postJson(route('manufacturing.orders.assemble'), array_replace($payload, [$field => $value]))->assertStatus(422)->assertJsonValidationErrors('operation_key');
        }

        $this->assertSame(1, DB::table('manufacturing_orders')->count());
    }

    public function test_the_assembly_service_compares_the_due_date_of_a_replayed_key(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $productId = (int) DB::table('catalog_products')->where('sku', 'BREAD')->value('id');
        $service = $this->app->make(AssemblyService::class);
        $this->actingAs($this->owner);

        $first = $service->assemble(new OrderInput($productId, $this->locationId, '10', '2030-02-01'), 'assemble-due-0001', null, null, $this->owner->id);

        $this->assertSame($first->id, $service->assemble(new OrderInput($productId, $this->locationId, '10', '2030-02-01'), 'assemble-due-0001', null, null, $this->owner->id)->id);
        $this->expectException(InvalidProduction::class);

        $service->assemble(new OrderInput($productId, $this->locationId, '10', '2030-03-01'), 'assemble-due-0001', null, null, $this->owner->id);
    }

    public function test_completions_are_immutable_and_covered_by_the_purge(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $completionId = (int) $this->complete($id, ['good_quantity' => '10'])->assertCreated()->json('completion.id');

        $completion = Completion::query()->findOrFail($completionId);
        $this->assertFalse($completion->update(['reason' => 'edit']));
        $this->assertFalse($completion->delete());
        $this->assertNull(DB::table('manufacturing_completions')->where('id', $completionId)->value('reason'));

        $this->app->make(TenantDataPurge::class)->purge($this->tenantId);

        $this->assertSame(0, DB::table('manufacturing_completions')->count());
        $this->assertSame(0, DB::table('manufacturing_completion_lines')->count());
        $this->assertSame(0, DB::table('manufacturing_completion_line_lots')->count());
    }

    public function test_the_completion_service_refuses_to_run_when_the_orders_flag_is_off(): void
    {
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $order = ProductionOrder::query()->findOrFail($id);
        $this->disableFeature('manufacturing.orders');

        foreach ([
            fn () => $this->app->make(CompletionWriter::class)->complete($order, new CompletionInput('flag-off-0001', '1'), null),
            fn () => $this->app->make(ProductionOrderWriter::class)->start($order, null),
            fn () => $this->app->make(ProductionOrderWriter::class)->close($order, 'x', null),
        ] as $action) {
            try {
                $action();
                $this->fail('The service ran although the flag is off.');
            } catch (InvalidProduction $exception) {
                $this->assertSame('feature_disabled', $exception->reason);
            }
        }

        $this->assertSame(0, DB::table('manufacturing_completions')->count());
        $this->assertSame('4.000', $this->stock('FLOUR'));
    }

    private function consumed(int $orderId): string
    {
        return (string) DB::table('manufacturing_order_components')->where('order_id', $orderId)->orderBy('line_no')->value('consumed_quantity');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function complete(int $orderId, array $payload): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $orderId), array_replace(['operation_key' => 'op-'.bin2hex(random_bytes(6))], $payload));
    }

    private function releasedOrder(): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10'])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    private function activeBom(): void
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', [
            'output_quantity' => '2',
            'valid_from' => '2026-01-01',
            'lines' => [
                ['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '10'],
                ['component_sku' => 'YEAST', 'quantity' => '0.007'],
            ],
        ]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function receive(string $sku, string $quantity, array $lots = []): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: $this->productId($sku),
            quantity: $quantity,
            reason: StockMovementReason::Receipt,
            lots: $lots,
        ));
    }

    private function productId(string $sku): int
    {
        return (int) DB::table('catalog_products')->where('sku', $sku)->value('id');
    }

    private function level(string $sku): ?string
    {
        return $this->app->make(StockLedger::class)->level($this->locationId, $this->productId($sku))?->quantity;
    }

    private function stock(string $sku): string
    {
        return $this->level($sku) ?? '0.000';
    }
}
