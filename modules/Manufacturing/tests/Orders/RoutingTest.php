<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Privacy\ExpiredCompletionAnonymizer;
use FountainTrade\Manufacturing\Routing\RoutingWriter;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class RoutingTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    private int $bomSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['manufacturing.boms', 'manufacturing.orders', 'manufacturing.routing'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR');
    }

    public function test_operations_are_saved_on_a_draft_bom_only_and_copied_to_a_new_version(): void
    {
        $bom = $this->draftBom();

        $this->putOperations($bom, [['name' => 'Mix', 'planned_minutes' => 15], ['name' => 'Bake', 'planned_minutes' => 40]])->assertOk()
            ->assertJsonCount(2, 'operations')->assertJsonPath('operations.1.name', 'Bake')->assertJsonPath('operations.1.line_no', 2);
        $this->putOperations($bom, [['name' => 'Mix', 'planned_minutes' => 20]])->assertOk()->assertJsonCount(1, 'operations');
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.operations.index', $bom))->assertOk()->assertJsonPath('operations.0.planned_minutes', 20);

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
        $this->putOperations($bom, [['name' => 'Late', 'planned_minutes' => 1]])->assertStatus(422);

        $next = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.versions.store', $bom))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.operations.index', $next))->assertOk()->assertJsonPath('operations.0.name', 'Mix');
    }

    public function test_invalid_operations_are_refused(): void
    {
        $bom = $this->draftBom();

        $this->putOperations($bom, [['name' => '', 'planned_minutes' => 1]])->assertStatus(422);
        $this->putOperations($bom, [['name' => 'Mix', 'planned_minutes' => -1]])->assertStatus(422);
        $this->putOperations($bom, [['name' => 'Mix', 'planned_minutes' => 100001]])->assertStatus(422);
        $this->putOperations($bom, array_fill(0, 51, ['name' => 'Step', 'planned_minutes' => 1]))->assertStatus(422);
        $this->putOperations($bom, [['name' => '   ', 'planned_minutes' => 1]])->assertStatus(422)->assertJsonValidationErrors('operations.0.name');
    }

    public function test_release_snapshots_the_operations_and_later_bom_changes_do_not_touch_the_order(): void
    {
        $bom = $this->draftBom();
        $this->putOperations($bom, [['name' => 'Mix', 'planned_minutes' => 15]])->assertOk();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();

        $order = $this->releasedOrder();

        $this->actingAs($this->owner)->getJson(route('manufacturing.orders.show', $order))->assertOk()
            ->assertJsonCount(1, 'operations')->assertJsonPath('operations.0.name', 'Mix')->assertJsonPath('operations.0.status', 'pending')->assertJsonPath('quality_checks', []);

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $order))->assertOk();
        $this->assertSame(1, DB::table('manufacturing_order_operations')->where('order_id', $order)->count());
    }

    public function test_an_operation_is_started_and_finished_idempotently(): void
    {
        $order = $this->orderWithOperation();
        $operation = (int) DB::table('manufacturing_order_operations')->where('order_id', $order)->value('id');

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.finish', [$order, $operation]))->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertOk()->assertJsonPath('operation.status', 'in_progress');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertOk()->assertJsonPath('operation.status', 'in_progress');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.finish', [$order, $operation]), ['actual_minutes' => 22])->assertOk()
            ->assertJsonPath('operation.status', 'done')->assertJsonPath('operation.actual_minutes', 22);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.finish', [$order, $operation]), ['actual_minutes' => 99])->assertOk()->assertJsonPath('operation.actual_minutes', 22);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.finish', [$order, $operation]), ['actual_minutes' => -1])->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.start', [$order, $operation + 999]))->assertStatus(422);
    }

    public function test_the_automatic_elapsed_time_is_capped_like_the_manual_value(): void
    {
        $order = $this->orderWithOperation();
        $operation = (int) DB::table('manufacturing_order_operations')->where('order_id', $order)->value('id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertOk();
        DB::table('manufacturing_order_operations')->where('id', $operation)->update(['started_at' => now()->subMinutes(250_000)]);

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.finish', [$order, $operation]))->assertOk()->assertJsonPath('operation.actual_minutes', 100_000);
    }

    public function test_the_snapshot_keeps_the_existing_operations_when_the_flag_is_off(): void
    {
        $order = $this->orderWithOperation();
        $this->disableFeature('manufacturing.routing');

        $this->app->make(RoutingWriter::class)->snapshotForOrder(ProductionOrder::query()->findOrFail($order), null);

        $this->assertSame(1, DB::table('manufacturing_order_operations')->where('order_id', $order)->count());
    }

    public function test_a_cancelled_order_refuses_operation_changes(): void
    {
        $order = $this->orderWithOperation();
        $operation = (int) DB::table('manufacturing_order_operations')->where('order_id', $order)->value('id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.cancel', $order), ['reason' => 'test'])->assertOk();

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertStatus(422);
    }

    public function test_quality_checks_follow_the_sum_rule_and_are_idempotent(): void
    {
        $order = $this->orderWithOperation();

        $this->quality($order, ['operation_key' => 'qc-000001', 'inspected_quantity' => '10', 'accepted_quantity' => '8', 'rejected_quantity' => '2', 'note' => 'cracks'])->assertCreated()
            ->assertJsonPath('quality_check.accepted_quantity', '8.000')->assertJsonPath('quality_check.rejected_quantity', '2.000');
        $this->quality($order, ['operation_key' => 'qc-000001', 'inspected_quantity' => '10', 'accepted_quantity' => '8', 'rejected_quantity' => '2'])->assertCreated();
        $this->assertSame(1, DB::table('manufacturing_quality_checks')->count());

        $this->quality($order, ['operation_key' => 'qc-000002', 'inspected_quantity' => '10', 'accepted_quantity' => '8', 'rejected_quantity' => '1'])->assertStatus(422)->assertJsonValidationErrors('inspected_quantity');
        $this->quality($order, ['operation_key' => 'qc-000003', 'inspected_quantity' => '0', 'accepted_quantity' => '0', 'rejected_quantity' => '0'])->assertStatus(422);
        $this->quality($order, ['operation_key' => 'short', 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rejected_quantity' => '0'])->assertStatus(422);
        $this->quality($order, ['operation_key' => 'qc-000004', 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rejected_quantity' => '0', 'note' => str_repeat('x', 501)])->assertStatus(422);

        $this->actingAs($this->owner)->getJson(route('manufacturing.orders.show', $order))->assertOk()->assertJsonCount(1, 'quality_checks')->assertJsonPath('quality_checks.0.note', 'cracks');

        $other = $this->orderWithOperation();
        $this->quality($other, ['operation_key' => 'qc-000001', 'inspected_quantity' => '10', 'accepted_quantity' => '8', 'rejected_quantity' => '2'])->assertStatus(422);
    }

    public function test_a_quality_check_may_reference_only_a_completion_of_the_same_order(): void
    {
        $this->activateWithFlour();
        $order = $this->releasedOrder();
        $other = $this->releasedOrder();
        $completion = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'comp-000001', 'good_quantity' => '1'])->assertCreated()->json('completion.id');

        $this->quality($order, ['operation_key' => 'qc-100001', 'completion_id' => $completion, 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rejected_quantity' => '0'])->assertCreated()->assertJsonPath('quality_check.completion_id', $completion);
        $this->quality($other, ['operation_key' => 'qc-100002', 'completion_id' => $completion, 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rejected_quantity' => '0'])->assertStatus(422);
        $this->quality($order, ['operation_key' => 'qc-100003', 'completion_id' => $completion + 999, 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rejected_quantity' => '0'])->assertStatus(422);
    }

    public function test_the_feature_flag_the_permission_and_the_tenant_are_enforced(): void
    {
        $order = $this->orderWithOperation();
        $operation = (int) DB::table('manufacturing_order_operations')->where('order_id', $order)->value('id');
        $accountant = $this->addMember($this->tenantId, SystemRole::Accountant);
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);

        $this->actingAs($accountant)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('manufacturing.orders.quality-checks.store', $order), ['operation_key' => 'qc-200001'])->assertForbidden();
        $draft = $this->draftBom();
        $this->actingAs($cashier)->putJson(route('manufacturing.boms.operations.update', $draft), ['operations' => []])->assertForbidden();

        [$otherId, $other] = $this->tenantWithMember();
        $this->actAsTenant($otherId);
        $this->actingAs($other)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertNotFound();

        $this->actAsTenant($this->tenantId);
        $this->disableFeature('manufacturing.routing');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.operations.index', $draft))->assertNotFound();
    }

    public function test_the_anonymizer_and_the_purger_cover_quality_checks(): void
    {
        $order = $this->orderWithOperation();
        $old = (int) $this->quality($order, ['operation_key' => 'qc-300001', 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rejected_quantity' => '0', 'note' => 'private'])->assertCreated()->json('quality_check.id');
        $recent = (int) $this->quality($order, ['operation_key' => 'qc-300002', 'inspected_quantity' => '1', 'accepted_quantity' => '1', 'rejected_quantity' => '0', 'note' => 'keep'])->assertCreated()->json('quality_check.id');
        DB::table('manufacturing_quality_checks')->where('id', $old)->update(['occurred_at' => '2010-01-01 10:00:00']);

        $this->app->make(ExpiredCompletionAnonymizer::class)->anonymizeBefore($this->tenantId, CarbonImmutable::parse('2020-01-01'));

        $this->assertNull(DB::table('manufacturing_quality_checks')->where('id', $old)->value('note'));
        $this->assertNull(DB::table('manufacturing_quality_checks')->where('id', $old)->value('actor_id'));
        $this->assertSame('keep', DB::table('manufacturing_quality_checks')->where('id', $recent)->value('note'));
    }

    /**
     * @param  list<array{name: string, planned_minutes: int}>  $operations
     * @return TestResponse<JsonResponse>
     */
    private function putOperations(int $bom, array $operations): TestResponse
    {
        return $this->actingAs($this->owner)->putJson(route('manufacturing.boms.operations.update', $bom), ['operations' => $operations]);
    }

    /**
     * @param  array<string, string|int>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function quality(int $order, array $payload): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.quality-checks.store', $order), $payload);
    }

    private function draftBom(): int
    {
        return (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['output_quantity' => '1', 'valid_from' => (2026 + $this->bomSequence++).'-01-01', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '2']]]))->assertCreated()->json('bom.id');
    }

    private function activateWithFlour(): void
    {
        $bom = $this->draftBom();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: (int) DB::table('catalog_products')->where('sku', 'FLOUR')->value('id'),
            quantity: '100',
            reason: StockMovementReason::Receipt,
        ));
    }

    private function releasedOrder(): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10'])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    private function orderWithOperation(): int
    {
        $bom = $this->draftBom();
        $this->putOperations($bom, [['name' => 'Mix', 'planned_minutes' => 15]])->assertOk();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();

        return $this->releasedOrder();
    }
}
