<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Privacy\ManufacturingTenantData;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\TestCase;

final class ReversalTest extends TestCase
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

        foreach (['BREAD' => 'finished_good', 'CRUST' => 'finished_good', 'FLOUR' => 'raw_material', 'GRAIN' => 'raw_material', 'YEAST' => 'raw_material'] as $sku => $type) {
            $this->createProduct($this->tenantId, $sku, $type);
        }
    }

    public function test_a_bom_keeps_by_products_with_cost_shares_and_copies_them_to_new_versions(): void
    {
        $id = $this->bom(['outputs' => [['sku' => 'CRUST', 'quantity' => '0,5', 'cost_share_percent' => '12,5']]]);

        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.show', $id))->assertOk()
            ->assertJsonPath('bom.outputs.0.product.sku', 'CRUST')->assertJsonPath('bom.outputs.0.quantity', '0.500')->assertJsonPath('bom.outputs.0.cost_share_percent', '12.50');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
        $next = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.versions.store', $id))->assertCreated()->json('bom.id');

        $this->assertSame(1, DB::table('manufacturing_bom_outputs')->where('bom_id', $next)->count());
    }

    public function test_by_product_rules_are_validated(): void
    {
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->payload(['outputs' => [['sku' => 'BREAD', 'quantity' => '1']]]))->assertUnprocessable();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->payload(['outputs' => [['sku' => 'CRUST', 'quantity' => '1'], ['sku' => 'CRUST', 'quantity' => '1']]]))->assertUnprocessable();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->payload(['outputs' => [['sku' => 'CRUST', 'quantity' => '0']]]))->assertUnprocessable();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->payload(['outputs' => [['sku' => 'CRUST', 'quantity' => '1', 'cost_share_percent' => '101']]]))->assertUnprocessable();
    }

    public function test_a_completion_receives_by_products_proportionally_or_by_override(): void
    {
        $this->activate($this->bom(['outputs' => [['sku' => 'CRUST', 'quantity' => '0,5']]]));
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '4'])->assertCreated();
        $this->assertSame('1.000', $this->stock('CRUST'));
        $this->complete($id, ['good_quantity' => '2', 'by_products' => [['sku' => 'CRUST', 'quantity' => '3']]])->assertCreated();
        $this->assertSame('4.000', $this->stock('CRUST'));
        $this->complete($id, ['good_quantity' => '1', 'by_products' => [['sku' => 'YEAST', 'quantity' => '1']]])->assertJsonValidationErrors('by_products');
    }

    public function test_the_reversal_reason_is_exported_and_erased_with_the_personal_data(): void
    {
        $this->activate($this->bom());
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '2'])->assertCreated()->json('completion.id');
        $this->reverse($id, $completion, ['reason' => 'Anna dropped the tray'])->assertCreated();

        $records = $this->app->make(ManufacturingTenantData::class)->collectForTenant($this->tenantId)->records;
        $this->assertContains('Anna dropped the tray', array_column($records, 'reason'));

        $this->app->make(ManufacturingTenantData::class)->eraseTenant($this->tenantId);
        $this->assertSame(0, DB::table('manufacturing_completions')->whereNotNull('reason')->count());
        $this->assertSame(0, DB::table('manufacturing_completions')->whereNotNull('actor_id')->count());
    }

    public function test_a_reversal_replays_only_for_the_same_reason(): void
    {
        $this->activate($this->bom());
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '2'])->assertCreated()->json('completion.id');
        $payload = ['operation_key' => 'rev-reason-0001', 'reason' => 'Wrong batch'];

        $first = $this->reverse($id, $completion, $payload)->assertCreated();

        $this->reverse($id, $completion, $payload)->assertOk()->assertJsonPath('completion.id', $first->json('completion.id'));
        $this->reverse($id, $completion, array_replace($payload, ['reason' => 'Another reason']))->assertStatus(422)->assertJsonValidationErrors('operation_key');
    }

    public function test_a_by_product_override_is_capped_to_a_multiple_of_the_expected_quantity(): void
    {
        $this->activate($this->bom(['outputs' => [['sku' => 'CRUST', 'quantity' => '0,1']]]));
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '1', 'by_products' => [['sku' => 'CRUST', 'quantity' => '999999']]])->assertStatus(422)->assertJsonValidationErrors('by_products');
        $this->assertSame(0, DB::table('manufacturing_completions')->count());
    }

    public function test_by_products_are_received_cumulatively_so_partial_completions_lose_nothing(): void
    {
        $this->activate($this->bom(['output_quantity' => '3', 'outputs' => [['sku' => 'CRUST', 'quantity' => '1']]]));
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        foreach (['0.333', '0.666', '1.000'] as $expected) {
            $this->complete($id, ['good_quantity' => '1'])->assertCreated();
            $this->assertSame($expected, $this->stock('CRUST'));
        }
    }

    public function test_by_products_stay_consistent_across_a_partial_reversal_and_a_new_completion(): void
    {
        $this->activate($this->bom(['output_quantity' => '3', 'outputs' => [['sku' => 'CRUST', 'quantity' => '1']]]));
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $first = (int) $this->complete($id, ['good_quantity' => '1'])->assertCreated()->json('completion.id');
        $this->complete($id, ['good_quantity' => '1'])->assertCreated();

        $this->reverse($id, $first, [])->assertCreated();
        $this->assertSame('0.333', $this->stock('CRUST'));
        $this->complete($id, ['good_quantity' => '1'])->assertCreated();

        $this->assertSame('0.666', $this->stock('CRUST'));
        $this->assertSame('2.000', DB::table('manufacturing_orders')->where('id', $id)->value('completed_quantity'));
    }

    public function test_a_unique_key_violation_on_a_reversal_becomes_a_validation_error_and_books_nothing(): void
    {
        $this->activate($this->bom());
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '2'])->assertCreated()->json('completion.id');
        Completion::creating(static function (): never {
            throw new UniqueConstraintViolationException('mariadb', 'insert into manufacturing_completions', [], new PDOException('duplicate'));
        });

        $this->reverse($id, $completion, [])->assertStatus(422)->assertJsonValidationErrors('operation_key');

        Completion::flushEventListeners();
        $this->assertSame(1, DB::table('manufacturing_completions')->count());
        $this->assertSame('2.000', $this->stock('BREAD'));
    }

    public function test_a_substitute_is_consumed_by_ratio_and_counts_as_the_original_component(): void
    {
        $this->activate($this->bom(['lines' => [['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '10', 'substitutes' => [['sku' => 'GRAIN', 'ratio' => '2']]], ['component_sku' => 'YEAST', 'quantity' => '0.007']]]));
        $this->receive('GRAIN', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '10', 'substitutions' => [['component_sku' => 'FLOUR', 'substitute_sku' => 'GRAIN']]])->assertCreated()
            ->assertJsonPath('completion.lines.0.substitute', true)->assertJsonPath('completion.lines.0.equivalent_quantity', '2.750');

        $this->assertSame('4.500', $this->stock('GRAIN'));
        $this->assertSame('2.750', DB::table('manufacturing_order_components')->where('order_id', $id)->orderBy('line_no')->value('consumed_quantity'));
    }

    public function test_a_substitute_outside_the_bom_is_rejected(): void
    {
        $this->activate($this->bom());
        $this->receive('GRAIN', '10');
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '1', 'substitutions' => [['component_sku' => 'FLOUR', 'substitute_sku' => 'GRAIN']]])->assertJsonValidationErrors('substitutions');
        $this->assertSame(0, DB::table('manufacturing_completions')->count());
    }

    public function test_a_reversal_restores_stock_lots_and_order_totals_and_works_once(): void
    {
        $this->activate($this->bom(['outputs' => [['sku' => 'CRUST', 'quantity' => '0,5']]]));
        $this->receive('FLOUR', '4', [new StockLotQuantity('F1', '2027-12-31', '4')]);
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '4', 'lot_number' => 'B1', 'expires_on' => '2027-06-01'])->assertCreated()->json('completion.id');

        $response = $this->reverse($id, $completion, ['reason' => 'Wrong batch'])->assertCreated();

        $response->assertJsonPath('completion.type', 'reversal')->assertJsonPath('completion.reverses_id', $completion)->assertJsonPath('order.completed_quantity', '0.000')->assertJsonPath('order.status', 'in_progress');
        $this->assertSame('4.000', $this->stock('FLOUR'));
        $this->assertSame('1.000', $this->stock('YEAST'));
        $this->assertSame('0.000', $this->stock('BREAD'));
        $this->assertSame('0.000', $this->stock('CRUST'));
        $this->assertSame('0.000', DB::table('manufacturing_order_components')->where('order_id', $id)->max('consumed_quantity'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.completion.reversed')->count());
        $this->reverse($id, $completion, ['reason' => 'Again'])->assertJsonValidationErrors('completion');
        $this->complete($id, ['good_quantity' => '10'])->assertCreated()->assertJsonPath('order.status', 'closed');
    }

    public function test_a_reversal_replays_by_operation_key_and_rejects_a_reused_key(): void
    {
        $this->activate($this->bom());
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $first = (int) $this->complete($id, ['good_quantity' => '2'])->assertCreated()->json('completion.id');
        $second = (int) $this->complete($id, ['good_quantity' => '2'])->assertCreated()->json('completion.id');

        $this->reverse($id, $first, ['operation_key' => 'rev-key-0001'])->assertCreated();
        $this->reverse($id, $first, ['operation_key' => 'rev-key-0001'])->assertOk();
        $this->reverse($id, $second, ['operation_key' => 'rev-key-0001'])->assertJsonValidationErrors('operation_key');
        $this->assertSame(1, DB::table('manufacturing_completions')->where('type', 'reversal')->count());
    }

    public function test_a_reversal_with_missing_output_stock_rolls_back_and_a_reversal_cannot_be_reversed(): void
    {
        $this->activate($this->bom());
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '4'])->assertCreated()->json('completion.id');
        $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: $this->productId('BREAD'), quantity: '-3', reason: StockMovementReason::Adjustment));

        $this->reverse($id, $completion, [])->assertJsonValidationErrors('components');

        $this->assertSame(1, DB::table('manufacturing_completions')->count());
        $this->assertSame('1.000', $this->stock('BREAD'));
        $this->assertSame('4.000', DB::table('manufacturing_orders')->where('id', $id)->value('completed_quantity'));
    }

    public function test_only_users_who_manage_orders_can_reverse(): void
    {
        $this->activate($this->bom());
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1');
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '2'])->assertCreated()->json('completion.id');
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);

        $this->actingAs($cashier)->postJson(route('manufacturing.orders.reverse', [$id, $completion]), ['operation_key' => 'rev-key-0009', 'reason' => 'x'])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $this->bomPayload('BREAD', array_replace([
            'output_quantity' => '2',
            'valid_from' => '2026-01-01',
            'lines' => [
                ['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '10'],
                ['component_sku' => 'YEAST', 'quantity' => '0.007'],
            ],
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function bom(array $overrides = []): int
    {
        return (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->payload($overrides))->assertCreated()->json('bom.id');
    }

    private function activate(int $id): void
    {
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
    }

    private function releasedOrder(): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10'])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function complete(int $orderId, array $payload): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $orderId), array_replace(['operation_key' => 'op-'.bin2hex(random_bytes(6))], $payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function reverse(int $orderId, int $completionId, array $payload): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$orderId, $completionId]), array_replace(['operation_key' => 'rev-'.bin2hex(random_bytes(6)), 'reason' => 'Mistake'], $payload));
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function receive(string $sku, string $quantity, array $lots = []): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: $this->productId($sku), quantity: $quantity, reason: StockMovementReason::Receipt, lots: $lots));
    }

    private function productId(string $sku): int
    {
        return (int) DB::table('catalog_products')->where('sku', $sku)->value('id');
    }

    private function stock(string $sku): string
    {
        $level = $this->app->make(StockLedger::class)->level($this->locationId, $this->productId($sku));

        return $level === null ? '0.000' : $level->quantity;
    }
}
