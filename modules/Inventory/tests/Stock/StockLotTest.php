<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Inventory\Contracts\InsufficientLotStock;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockLots;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockTransferInput;
use FountainTrade\Inventory\Contracts\StockTransferLineInput;
use FountainTrade\Inventory\Contracts\StockTransfers;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Throwable;

final class StockLotTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    private int $locationId;

    private int $productId;

    private StockLedger $ledger;

    private StockLots $lots;

    private int $tenantId;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId)->id;
        [$this->productId] = $this->createProduct($this->tenantId);
        $this->actAsTenant($this->tenantId);
        $this->ledger = $this->app->make(StockLedger::class);
        $this->lots = $this->app->make(StockLots::class);
    }

    public function test_a_receipt_with_a_lot_creates_it_and_later_receipts_top_it_up(): void
    {
        $first = $this->receive('6', 'L-1', $this->day(30));
        $this->receive('4', 'l-1');

        $lots = $this->lots->forProduct($this->locationId, $this->productId);

        $this->assertCount(1, $lots);
        $this->assertSame('10.000', $lots[0]->quantity);
        $this->assertSame($this->day(30), $lots[0]->expiresOn);
        $this->assertSame('L-1', $first->lots[0]->lotNumber);
        $this->assertSame('6.000', $first->lots[0]->quantity);
        $this->assertSame('10.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_a_lot_cannot_change_its_expiry_and_invalid_input_is_rejected(): void
    {
        $this->receive('5', 'L-1', $this->day(30));

        $this->assertRejected(fn () => $this->receive('1', 'L-1', $this->day(60)), InvalidStockLot::class);
        $this->assertRejected(fn () => $this->receive('1', 'L-2', '2026-02-30'), InvalidStockLot::class);
        $this->assertRejected(fn () => $this->receive('1', "bad\nlot"), InvalidStockLot::class);
        $this->assertRejected(fn () => $this->receive('1', str_repeat('x', 65)), InvalidStockLot::class);
        $this->assertSame('5.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_an_issue_without_a_lot_follows_fefo_and_keeps_stock_without_expiry_for_last(): void
    {
        $this->receive('5', 'LATE', $this->day(10));
        $this->receive('5', 'SOON', $this->day(5));
        $this->receive('5', 'NONE');

        $first = $this->issue('7');
        $second = $this->issue('5');

        $this->assertSame(['SOON' => '-5.000', 'LATE' => '-2.000'], $this->byLot($first->lots));
        $this->assertSame(['LATE' => '-3.000', 'NONE' => '-2.000'], $this->byLot($second->lots));
        $this->assertSame('3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_untracked_stock_is_consumed_after_the_lots(): void
    {
        $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '10', StockMovementReason::Receipt));
        $this->receive('5', 'L-1', $this->day(20));

        $movement = $this->issue('12');

        $this->assertSame(['L-1' => '-5.000'], $this->byLot($movement->lots));
        $this->assertSame('3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
        $this->assertSame([], $this->lots->forProduct($this->locationId, $this->productId));
        $this->assertRejected(fn () => $this->issue('4'), InsufficientStock::class);
    }

    public function test_expired_lots_are_never_issued_but_an_adjustment_writes_them_off(): void
    {
        $this->receive('3', 'OLD', $this->day(-2));
        $this->receive('5', 'GOOD', $this->day(40));

        $this->assertRejected(fn () => $this->issue('6'), InsufficientStock::class);
        $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-1', StockMovementReason::Issue, lots: [new StockLotQuantity('OLD', null, '1')])), InvalidStockLot::class);
        $this->assertSame(['GOOD' => '-5.000'], $this->byLot($this->issue('5')->lots));

        $writeOff = $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-3', StockMovementReason::Adjustment));

        $this->assertSame(['OLD' => '-3.000'], $this->byLot($writeOff->lots));
        $this->assertSame('0.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_an_explicit_lot_is_taken_exactly_and_a_shortage_is_rejected(): void
    {
        $this->receive('5', 'A', $this->day(10));
        $this->receive('5', 'B', $this->day(50));

        $movement = $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-6', StockMovementReason::Issue, lots: [new StockLotQuantity('B', null, '4')]));

        $this->assertSame(['B' => '-4.000', 'A' => '-2.000'], $this->byLot($movement->lots));
        $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-3', StockMovementReason::Issue, lots: [new StockLotQuantity('B', null, '3')])), InsufficientLotStock::class);
        $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-1', StockMovementReason::Issue, lots: [new StockLotQuantity('NOPE', null, '1')])), InsufficientLotStock::class);
        $this->assertSame('4.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_the_lot_quantities_must_fit_in_the_movement(): void
    {
        $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '2', StockMovementReason::Receipt, lots: [new StockLotQuantity('A', null, '3')])), InvalidStockLot::class);
        $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '2', StockMovementReason::Receipt, lots: [new StockLotQuantity('A', null, '0')])), InvalidStockLot::class);
        $this->assertNull($this->ledger->level($this->locationId, $this->productId));
        $this->assertSame(0, DB::table('inventory_stock_lots')->count());
    }

    public function test_a_transfer_moves_the_lots_to_the_destination(): void
    {
        $destination = $this->createLocation($this->tenantId, ['code' => 'B', 'name' => 'Second'])->id;
        $this->receive('5', 'SOON', $this->day(5));
        $this->receive('5', 'LATE', $this->day(50));

        $this->app->make(StockTransfers::class)->transfer(new StockTransferInput($this->locationId, $destination, [new StockTransferLineInput($this->productId, '7')]));

        $moved = $this->lots->forProduct($destination, $this->productId);
        $left = $this->lots->forProduct($this->locationId, $this->productId);

        $this->assertSame(['SOON' => '5.000', 'LATE' => '2.000'], array_column(array_map(static fn ($lot): array => [$lot->lotNumber, $lot->quantity], $moved), 1, 0));
        $this->assertSame($this->day(5), $moved[0]->expiresOn);
        $this->assertSame(['LATE' => '3.000'], array_column(array_map(static fn ($lot): array => [$lot->lotNumber, $lot->quantity], $left), 1, 0));
        $this->assertSame('7.000', $this->ledger->level($destination, $this->productId)?->quantity);
    }

    public function test_a_transfer_rejects_a_destination_lot_with_another_expiry_instead_of_failing_with_a_server_error(): void
    {
        $destination = $this->createLocation($this->tenantId, ['code' => 'B', 'name' => 'Second'])->id;
        $this->receive('5', 'X', $this->day(5));
        $this->receiveAt($destination, '2', 'X', $this->day(9));

        $this->actingAs($this->manager)->postJson(route('inventory.transfers.store'), [
            'from_location_id' => $this->locationId,
            'to_location_id' => $destination,
            'lines' => [['product_sku' => 'SKU-1', 'quantity' => '3']],
        ])->assertUnprocessable()->assertJsonValidationErrors('lines');

        $this->assertSame('5.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
        $this->assertSame('2.000', $this->ledger->level($destination, $this->productId)?->quantity);
        $this->assertSame(0, DB::table('inventory_stock_transfers')->count());
    }

    public function test_a_transfer_merges_a_lot_without_expiry_into_the_destination_lot_and_keeps_its_expiry(): void
    {
        $destination = $this->createLocation($this->tenantId, ['code' => 'B', 'name' => 'Second'])->id;
        $this->receive('4', 'N-1');
        $this->receiveAt($destination, '1', 'N-1', $this->day(8));
        $this->receive('3', 'N-2', $this->day(6));
        $this->receiveAt($destination, '1', 'N-2');

        $this->app->make(StockTransfers::class)->transfer(new StockTransferInput($this->locationId, $destination, [new StockTransferLineInput($this->productId, '7')]));

        $merged = array_column(array_map(static fn ($lot): array => [$lot->lotNumber, $lot->quantity.'|'.$lot->expiresOn], $this->lots->forProduct($destination, $this->productId)), 1, 0);
        ksort($merged);
        $this->assertSame(['N-1' => '5.000|'.$this->day(8), 'N-2' => '4.000|'.$this->day(6)], $merged);
    }

    public function test_explicit_and_fefo_allocations_of_one_lot_are_merged_into_a_single_entry(): void
    {
        $this->receive('10', 'L-1', $this->day(5));
        $this->receive('10', 'L-2', $this->day(9));

        $movement = $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-6', StockMovementReason::Issue, lots: [new StockLotQuantity('L-1', null, '2'), new StockLotQuantity('L-1', null, '1')]));

        $this->assertCount(1, $movement->lots);
        $this->assertSame(['L-1' => '-6.000'], $this->byLot($movement->lots));
        $this->assertSame(1, DB::table('inventory_stock_movement_lots')->where('movement_id', $movement->id)->count());
        $this->assertSame(['L-1' => '-6.000'], $this->byLot($this->ledger->history($this->locationId, $this->productId, 1)[0]->lots));
    }

    public function test_a_malformed_lot_quantity_is_an_invalid_lot_not_a_generic_movement_error(): void
    {
        $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '1', StockMovementReason::Receipt, lots: [new StockLotQuantity('L-1', null, 'abc')])), InvalidStockLot::class);

        $this->receive('5', 'L-1');
        $this->assertRejected(fn () => $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-2', StockMovementReason::Issue, lots: [new StockLotQuantity('L-1', null, '1,5x')])), InvalidStockLot::class);
    }

    public function test_the_expiring_contract_lists_lots_by_expiry_for_the_tenant_only(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->receive('1', 'OLD', $this->day(-1));
        $this->receive('1', 'SOON', $this->day(3));
        $this->receive('1', 'FAR', $this->day(90));
        $this->receive('1', 'NONE');
        $otherLocation = $this->createLocation($otherTenantId);
        [$otherProduct] = $this->createProduct($otherTenantId);
        $this->actAsTenant($otherTenantId);
        $this->ledger->record(new StockMovementInput($otherLocation->id, $otherProduct, '1', StockMovementReason::Receipt, lots: [new StockLotQuantity('THEIRS', $this->day(1), '1')]));
        $this->actAsTenant($this->tenantId);

        $expiring = $this->lots->expiring($this->day(30));

        $this->assertSame(['OLD', 'SOON'], array_map(static fn ($lot): string => $lot->lotNumber, $expiring));
        $this->assertSame([], $this->lots->expiring($this->day(30), 999999));
    }

    public function test_the_movement_form_records_a_lot_and_the_lots_page_lists_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'LOT-1', 'Yoghurt');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
            'product_sku' => 'LOT-1', 'reason' => 'receipt', 'quantity' => '8', 'lot_number' => 'Y-77', 'expires_on' => $this->day(3),
        ])->assertCreated()->assertJsonPath('movement.lots.0.lot_number', 'Y-77');

        $this->actingAs($manager)->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
            'product_sku' => 'LOT-1', 'reason' => 'receipt', 'quantity' => '5', 'lot_number' => 'Y-80',
        ])->assertCreated();

        $this->actingAs($manager)->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
            'product_sku' => 'LOT-1', 'reason' => 'issue', 'quantity' => '9', 'lot_number' => 'Y-77',
        ])->assertUnprocessable()->assertJsonValidationErrors('lot_number');

        $this->actingAs($manager)->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
            'product_sku' => 'LOT-1', 'reason' => 'receipt', 'quantity' => '1', 'lot_number' => 'Y-78', 'expires_on' => 'tomorrow',
        ])->assertUnprocessable()->assertJsonValidationErrors('expires_on');

        $this->actingAs($manager)->get(route('inventory.lots.index', ['location' => $location->id]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('lots', 1)
                ->where('lots.0.lot_number', 'Y-77')
                ->where('lots.0.quantity', '8.000')
                ->where('lots.0.days_left', 3)
                ->where('lots.0.name', 'Yoghurt')
                ->where('summary.expiring', 1)
                ->where('summary.expired', 0));
        $this->actingAs($manager)->get(route('inventory.stock.index', ['location' => $location->id]))
            ->assertInertia(fn (Assert $page): Assert => $page->where('expiring_count', 1)->where('movements.0.lots.0.lot_number', 'Y-80')->where('movements.1.lots.0.lot_number', 'Y-77'));
    }

    public function test_the_lots_page_filters_by_status_and_horizon(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'LOT-2', 'Milk');
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);

        foreach ([['OLD', -2], ['SOON', 5], ['FAR', 60]] as [$number, $offset]) {
            $ledger->record(new StockMovementInput($location->id, $productId, '1', StockMovementReason::Receipt, lots: [new StockLotQuantity($number, $this->day($offset), '1')]));
        }

        $ledger->record(new StockMovementInput($location->id, $productId, '1', StockMovementReason::Receipt, lots: [new StockLotQuantity('NOEXP', null, '1')]));
        $get = fn (array $query) => $this->actingAs($manager)->get(route('inventory.lots.index', ['location' => $location->id, ...$query]));

        $get([])->assertInertia(fn (Assert $page): Assert => $page->has('lots', 2)->where('lots.0.lot_number', 'OLD')->where('lots.0.expired', true));
        $get(['status' => 'expired'])->assertInertia(fn (Assert $page): Assert => $page->has('lots', 1)->where('lots.0.lot_number', 'OLD'));
        $get(['status' => 'all'])->assertInertia(fn (Assert $page): Assert => $page->has('lots', 4)->where('lots.3.lot_number', 'NOEXP'));
        $get(['days' => 90])->assertInertia(fn (Assert $page): Assert => $page->has('lots', 3)->where('filters.days', 90));
    }

    public function test_the_tenant_purge_removes_the_lot_rows(): void
    {
        $this->receive('2', 'L-1', $this->day(5));
        $this->issue('1');

        $this->app->make(TenantDataPurge::class)->purge($this->tenantId);

        $this->assertSame(0, DB::table('inventory_stock_lots')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, DB::table('inventory_stock_movement_lots')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_an_offline_sale_may_take_the_level_below_zero_and_still_consumes_the_lots(): void
    {
        $this->receive('5', 'L-1', $this->day(20));

        $movement = $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-8', StockMovementReason::Issue, allowNegative: true));

        $this->assertSame(['L-1' => '-5.000'], $this->byLot($movement->lots));
        $this->assertSame('-3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
        $this->assertSame([], $this->lots->forProduct($this->locationId, $this->productId));
    }

    public function test_a_lot_receipt_onto_a_negative_level_tracks_only_the_positive_level_after_it_and_the_product_stays_issuable(): void
    {
        $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-2', StockMovementReason::Issue, allowNegative: true));

        $movement = $this->receive('3', 'B', $this->day(30));

        $this->assertSame(['B' => '1.000'], $this->byLot($movement->lots));
        $this->assertSame('1.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
        $this->assertSame('1.000', $this->lots->forProduct($this->locationId, $this->productId)[0]->quantity);

        $this->issue('1');

        $this->assertSame('0.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
        $this->assertSame([], $this->lots->forProduct($this->locationId, $this->productId));
    }

    public function test_a_lot_receipt_that_does_not_lift_a_negative_level_above_zero_creates_no_lot(): void
    {
        $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-5', StockMovementReason::Issue, allowNegative: true));

        $movement = $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '3', StockMovementReason::Receipt, allowNegative: true, lots: [new StockLotQuantity('B', $this->day(30), '3')]));

        $this->assertSame([], $movement->lots);
        $this->assertSame('-2.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
        $this->assertSame(0, DB::table('inventory_stock_lots')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_a_lot_receipt_larger_than_the_negative_level_tracks_only_the_part_above_zero(): void
    {
        $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-5', StockMovementReason::Issue, allowNegative: true));

        $movement = $this->receive('8', 'B', $this->day(30));

        $this->assertSame(['B' => '3.000'], $this->byLot($movement->lots));
        $this->assertSame('3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_an_offline_sale_next_to_an_expired_lot_keeps_later_lot_receipts_and_issues_consistent(): void
    {
        $this->receive('5', 'OLD', $this->day(-1));
        $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-2', StockMovementReason::Issue, allowNegative: true));

        $this->assertSame('3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);

        $this->receive('4', 'NEW', $this->day(30));

        $lotSum = array_sum(array_map(static fn ($lot): float => (float) $lot->quantity, $this->lots->forProduct($this->locationId, $this->productId)));
        $this->assertSame(7.0, $lotSum);
        $this->assertSame('7.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);

        $this->issue('2');

        $this->assertRejected(fn () => $this->issue('1'), InsufficientStock::class);
        $this->assertSame('5.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    private function receive(string $quantity, string $lot, ?string $expiresOn = null): StockMovementData
    {
        return $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, $quantity, StockMovementReason::Receipt, lots: [new StockLotQuantity($lot, $expiresOn, $quantity)]));
    }

    private function receiveAt(int $locationId, string $quantity, string $lot, ?string $expiresOn = null): StockMovementData
    {
        return $this->ledger->record(new StockMovementInput($locationId, $this->productId, $quantity, StockMovementReason::Receipt, lots: [new StockLotQuantity($lot, $expiresOn, $quantity)]));
    }

    private function issue(string $quantity): StockMovementData
    {
        return $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, '-'.$quantity, StockMovementReason::Issue));
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     * @return array<string, string>
     */
    private function byLot(array $lots): array
    {
        return array_column(array_map(static fn (StockLotQuantity $lot): array => [$lot->lotNumber, $lot->quantity], $lots), 1, 0);
    }

    /**
     * @param  class-string<Throwable>  $exception
     */
    private function assertRejected(callable $callback, string $exception): void
    {
        try {
            $callback();
        } catch (Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);

            return;
        }

        $this->fail('Expected '.$exception.' was not thrown.');
    }
}
