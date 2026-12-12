<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

final class ProductionMovementTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    private StockLedger $ledger;

    private int $tenantId;

    private int $locationId;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId)->id;
        [$this->productId] = $this->createProduct($this->tenantId);
        $this->actAsTenant($this->tenantId);
        $this->ledger = $this->app->make(StockLedger::class);
    }

    public function test_the_production_reasons_run_in_their_own_direction(): void
    {
        $output = $this->move('10', StockMovementReason::ProductionOutput);
        $consumption = $this->move('-4', StockMovementReason::ProductionConsumption);

        $this->assertSame('production_output', $output->reason->value);
        $this->assertSame('production_consumption', $consumption->reason->value);
        $this->assertSame('6.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);

        $this->assertRejected(fn () => $this->move('-1', StockMovementReason::ProductionOutput), InvalidStockMovement::class);
        $this->assertRejected(fn () => $this->move('1', StockMovementReason::ProductionConsumption), InvalidStockMovement::class);
        $this->assertRejected(fn () => $this->move('0', StockMovementReason::ProductionReversal), InvalidStockMovement::class);
        $this->assertSame('6.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_the_reversal_reason_works_in_both_directions(): void
    {
        $this->move('5', StockMovementReason::ProductionReversal);
        $this->move('-2', StockMovementReason::ProductionReversal);

        $this->assertSame('3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_a_consumption_cannot_take_below_zero_or_from_an_expired_lot(): void
    {
        $this->move('3', StockMovementReason::Receipt, [new StockLotQuantity('OLD', $this->day(-2), '3')]);
        $this->move('5', StockMovementReason::Receipt, [new StockLotQuantity('GOOD', $this->day(40), '5')]);

        $this->assertRejected(fn () => $this->move('-6', StockMovementReason::ProductionConsumption), InsufficientStock::class);
        $this->assertRejected(fn () => $this->move('-1', StockMovementReason::ProductionConsumption, [new StockLotQuantity('OLD', null, '1')]), InvalidStockLot::class);

        $taken = $this->move('-5', StockMovementReason::ProductionConsumption);

        $this->assertSame('GOOD', $taken->lots[0]->lotNumber);
        $this->assertSame('3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_a_reversal_may_return_stock_to_an_expired_lot_and_take_it_out_again(): void
    {
        $this->move('4', StockMovementReason::ProductionReversal, [new StockLotQuantity('OLD', $this->day(-3), '4')]);
        $taken = $this->move('-4', StockMovementReason::ProductionReversal, [new StockLotQuantity('OLD', null, '4')]);

        $this->assertSame('-4.000', $taken->lots[0]->quantity);
        $this->assertSame('0.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_a_movement_keeps_an_optional_source_reference(): void
    {
        $recorded = $this->ledger->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: $this->productId,
            quantity: '2',
            reason: StockMovementReason::ProductionOutput,
            sourceType: 'manufacturing.completion',
            sourceId: 17,
        ));

        $this->assertSame('manufacturing.completion', $recorded->sourceType);
        $this->assertSame(17, $recorded->sourceId);
        $this->assertSame(17, $this->ledger->history($this->locationId, $this->productId)[0]->sourceId);
        $this->assertNull($this->move('1', StockMovementReason::Receipt)->sourceType);
    }

    public function test_the_source_type_is_stored_trimmed(): void
    {
        $recorded = $this->ledger->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: $this->productId,
            quantity: '1',
            reason: StockMovementReason::ProductionOutput,
            sourceType: '  manufacturing.completion ',
            sourceId: 3,
        ));

        $this->assertSame('manufacturing.completion', $recorded->sourceType);
        $this->assertSame('manufacturing.completion', DB::table('inventory_stock_movements')->value('source_type'));
    }

    public function test_the_production_reasons_never_take_the_stock_below_zero_even_when_negative_stock_is_allowed(): void
    {
        $this->move('2', StockMovementReason::Receipt);

        foreach ([[-5, StockMovementReason::ProductionConsumption], [5, StockMovementReason::ProductionOutput], [-5, StockMovementReason::ProductionReversal]] as [$quantity, $reason]) {
            $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput(
                locationId: $this->locationId,
                productId: $this->productId,
                quantity: (string) $quantity,
                reason: $reason,
                allowNegative: true,
            )), InvalidStockMovement::class);
        }

        $this->assertSame('2.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
        $this->assertSame(1, DB::table('inventory_stock_movements')->count());
    }

    public function test_a_half_or_malformed_source_reference_is_rejected_and_nothing_is_written(): void
    {
        foreach ([['x.y', null], [null, 4], ['', 4], ['Bad Type', 4], ['x.y', 0], [str_repeat('a', 65), 1]] as [$type, $id]) {
            $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput(
                locationId: $this->locationId,
                productId: $this->productId,
                quantity: '1',
                reason: StockMovementReason::Receipt,
                sourceType: $type,
                sourceId: $id,
            )), InvalidStockMovement::class);
        }

        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
    }

    public function test_the_manual_movement_form_does_not_accept_the_production_reasons(): void
    {
        $manual = array_map(static fn (StockMovementReason $reason): string => $reason->value, StockMovementReason::manual());

        $this->assertSame(['receipt', 'issue', 'adjustment'], $manual);
        $this->assertNotSame('', StockMovementReason::ProductionReversal->label());
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function move(string $quantity, StockMovementReason $reason, array $lots = []): StockMovementData
    {
        return $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, $quantity, $reason, lots: $lots));
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    /**
     * @param  class-string<Throwable>  $exception
     */
    private function assertRejected(callable $action, string $exception): void
    {
        try {
            $action();
        } catch (Throwable $caught) {
            $this->assertInstanceOf($exception, $caught);

            return;
        }

        $this->fail('Expected '.$exception);
    }
}
