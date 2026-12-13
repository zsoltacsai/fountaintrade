<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Contracts\MaterialRequirements;
use FountainTrade\Manufacturing\Events\MaterialShortageDetected;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class ShortageTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['manufacturing.boms', 'manufacturing.orders', 'manufacturing.purchase-suggestions'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);

        foreach (['BREAD' => 'finished_good', 'SEMI' => 'finished_good', 'FLOUR' => 'raw_material', '=EVIL' => 'raw_material'] as $sku => $type) {
            $this->createProduct($this->tenantId, $sku, $type);
        }
    }

    public function test_the_shortage_list_sums_the_open_orders_against_the_free_stock_with_the_earliest_due_date(): void
    {
        $this->bom('BREAD', [['component_sku' => 'FLOUR', 'quantity' => '0.5']]);
        $this->receive('FLOUR', '6');
        $first = $this->releasedOrder('BREAD', '10', '2026-12-30');
        $second = $this->releasedOrder('BREAD', '10', '2026-12-20');

        $response = $this->actingAs($this->owner)->getJson(route('manufacturing.shortages.index'))->assertOk();

        $response->assertJsonCount(1, 'lines')->assertJsonPath('lines.0.product.sku', 'FLOUR')->assertJsonPath('lines.0.required_quantity', '10.000')
            ->assertJsonPath('lines.0.free_quantity', '6.000')->assertJsonPath('lines.0.shortage_quantity', '4.000')->assertJsonPath('lines.0.needed_by', '2026-12-20')
            ->assertJsonPath('lines.0.order_ids', [$first, $second]);
        $this->assertCount(1, $this->app->make(MaterialRequirements::class)->shortages());
    }

    public function test_the_list_can_be_broken_down_from_semi_finished_to_raw_materials(): void
    {
        $this->bom('SEMI', [['component_sku' => 'FLOUR', 'quantity' => '2']]);
        $this->bom('BREAD', [['component_sku' => 'SEMI', 'quantity' => '1']]);
        $this->receive('SEMI', '4');
        $this->receive('FLOUR', '5');
        $this->releasedOrder('BREAD', '10', null);

        $this->actingAs($this->owner)->getJson(route('manufacturing.shortages.index'))->assertOk()->assertJsonPath('lines.0.product.sku', 'SEMI')->assertJsonPath('lines.0.shortage_quantity', '6.000');
        $this->actingAs($this->owner)->getJson(route('manufacturing.shortages.index', ['expand' => 1]))->assertOk()
            ->assertJsonCount(1, 'lines')->assertJsonPath('lines.0.product.sku', 'FLOUR')->assertJsonPath('lines.0.required_quantity', '12.000')->assertJsonPath('lines.0.shortage_quantity', '7.000');
    }

    public function test_releasing_an_order_with_a_shortage_announces_it_per_component(): void
    {
        $this->bom('BREAD', [['component_sku' => 'FLOUR', 'quantity' => '0.5']]);
        Event::fake([MaterialShortageDetected::class]);

        $this->releasedOrder('BREAD', '10', null);

        Event::assertDispatched(MaterialShortageDetected::class, static fn (MaterialShortageDetected $event): bool => $event->shortageQuantity === '5.000');
    }

    public function test_the_csv_export_neutralizes_formulas_and_the_feature_and_permission_gates_apply(): void
    {
        $this->bom('BREAD', [['component_sku' => '=EVIL', 'quantity' => '1']]);
        $this->releasedOrder('BREAD', '2', null);

        $csv = $this->actingAs($this->owner)->get(route('manufacturing.shortages.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=EVIL", $csv);
        $this->assertStringNotContainsString("\n=EVIL", $csv);

        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('manufacturing.shortages.index'))->assertForbidden();

        $this->disableFeature('manufacturing.purchase-suggestions');
        $this->actingAs($this->owner)->getJson(route('manufacturing.shortages.index'))->assertNotFound();
        $this->assertSame([], $this->app->make(MaterialRequirements::class)->shortages());
    }

    public function test_the_service_refuses_callers_without_the_orders_view_permission(): void
    {
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier);

        $this->expectException(AuthorizationException::class);

        $this->app->make(MaterialRequirements::class)->shortages();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function bom(string $product, array $lines): void
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload($product, ['output_quantity' => '1', 'valid_from' => '2026-01-01', 'lines' => $lines]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
    }

    private function releasedOrder(string $sku, string $quantity, ?string $due): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), array_filter(['product_sku' => $sku, 'location_id' => $this->locationId, 'planned_quantity' => $quantity, 'due_on' => $due]))->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    private function receive(string $sku, string $quantity): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: (int) DB::table('catalog_products')->where('sku', $sku)->value('id'), quantity: $quantity, reason: StockMovementReason::Receipt));
    }
}
