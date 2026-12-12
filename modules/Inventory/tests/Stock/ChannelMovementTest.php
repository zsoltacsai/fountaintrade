<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLevelReader;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

final class ChannelMovementTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    private StockLedger $ledger;

    private User $manager;

    private int $tenantId;

    private int $locationId;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId)->id;
        [$this->productId] = $this->createProduct($this->tenantId);
        $this->actAsTenant($this->tenantId);
        $this->ledger = $this->app->make(StockLedger::class);
    }

    public function test_the_channel_reasons_run_in_their_own_direction(): void
    {
        $return = $this->move('10', StockMovementReason::ChannelReturn);
        $sale = $this->move('-4', StockMovementReason::ChannelSale);

        $this->assertSame('channel_return', $return->reason->value);
        $this->assertSame('channel_sale', $sale->reason->value);
        $this->assertSame('6.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);

        $this->assertRejected(fn () => $this->move('1', StockMovementReason::ChannelSale), InvalidStockMovement::class);
        $this->assertRejected(fn () => $this->move('-1', StockMovementReason::ChannelReturn), InvalidStockMovement::class);
        $this->assertRejected(fn () => $this->move('0', StockMovementReason::ChannelSale), InvalidStockMovement::class);
        $this->assertSame('6.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_a_channel_sale_follows_the_issue_rules_for_stock_and_expiry(): void
    {
        $this->move('3', StockMovementReason::Receipt, [new StockLotQuantity('OLD', $this->day(-2), '3')]);
        $this->move('5', StockMovementReason::Receipt, [new StockLotQuantity('GOOD', $this->day(40), '5')]);

        $this->assertRejected(fn () => $this->move('-6', StockMovementReason::ChannelSale), InsufficientStock::class);
        $this->assertRejected(fn () => $this->move('-1', StockMovementReason::ChannelSale, [new StockLotQuantity('OLD', null, '1')]), InvalidStockLot::class);

        $taken = $this->move('-5', StockMovementReason::ChannelSale);

        $this->assertSame('GOOD', $taken->lots[0]->lotNumber);
        $this->assertSame('3.000', $this->ledger->level($this->locationId, $this->productId)?->quantity);
    }

    public function test_the_channel_reasons_never_take_the_stock_below_zero_even_when_negative_stock_is_allowed(): void
    {
        $this->move('2', StockMovementReason::Receipt);

        foreach ([[-5, StockMovementReason::ChannelSale], [5, StockMovementReason::ChannelReturn]] as [$quantity, $reason]) {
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

    public function test_a_channel_movement_keeps_its_source_reference(): void
    {
        $recorded = $this->ledger->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: $this->productId,
            quantity: '2',
            reason: StockMovementReason::ChannelReturn,
            sourceType: 'channels_order',
            sourceId: 41,
        ));

        $this->assertSame('channels_order', $recorded->sourceType);
        $this->assertSame(41, $recorded->sourceId);
    }

    public function test_the_manual_movement_form_rejects_the_channel_reasons(): void
    {
        $manual = array_map(static fn (StockMovementReason $reason): string => $reason->value, StockMovementReason::manual());

        $this->assertNotContains('channel_sale', $manual);
        $this->assertNotContains('channel_return', $manual);

        foreach (['channel_sale', 'channel_return'] as $reason) {
            $this->actingAs($this->manager)
                ->postJson(route('inventory.stock.movements.store', ['location' => $this->locationId]), [
                    'product_sku' => 'SKU-1',
                    'reason' => $reason,
                    'quantity' => '1',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('reason');
        }

        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
    }

    public function test_the_channel_reasons_have_labels_in_both_languages(): void
    {
        foreach (['en', 'hu'] as $locale) {
            app()->setLocale($locale);

            foreach ([StockMovementReason::ChannelSale, StockMovementReason::ChannelReturn] as $reason) {
                $this->assertStringNotContainsString('inventory::', $reason->label());
            }
        }

        app()->setLocale('hu');
        $this->assertSame('Csatornás eladás', StockMovementReason::ChannelSale->label());
    }

    public function test_the_level_reader_answers_many_products_with_one_query(): void
    {
        $second = $this->createLocation($this->tenantId)->id;

        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        foreach ([3, 27] as $count) {
            $ids = [];

            for ($i = 0; $i < $count; $i++) {
                [$productId] = $this->createProduct($this->tenantId, 'R'.$count.'-'.$i);
                $ids[] = $productId;
                $this->createStockLevel($this->tenantId, $this->locationId, $productId, '2.000');
                $this->createStockLevel($this->tenantId, $second, $productId, '1.000');
            }

            $queries = [];
            $levels = $this->app->make(StockLevelReader::class)->levelsFor($ids);

            $this->assertCount(1, $queries, implode(' | ', $queries));
            $this->assertCount($count * 2, $levels);
            $this->assertCount($count, $this->app->make(StockLevelReader::class)->levelsFor($ids, [$second]));
        }
    }

    public function test_the_level_reader_stays_inside_the_tenant_and_requires_a_context(): void
    {
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $otherLocation = $this->createLocation($otherTenant)->id;
        [$foreign] = $this->createProduct($otherTenant, 'FOREIGN');
        $this->createStockLevel($otherTenant, $otherLocation, $foreign, '9.000');

        $this->assertSame([], $this->app->make(StockLevelReader::class)->levelsFor([$foreign]));
        $this->assertSame([], $this->app->make(StockLevelReader::class)->levelsFor([]));

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);
        $this->app->make(StockLevelReader::class)->levelsFor([$foreign]);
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
