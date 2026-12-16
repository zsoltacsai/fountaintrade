<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientLotStock;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Costing\OrderCostTotals;
use FountainTrade\Manufacturing\Events\ProductionReversed;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\CompletionLine;
use FountainTrade\Manufacturing\Models\CompletionLineLot;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class ReversalWriter
{
    public function __construct(
        private StockLedger $ledger,
        private OrderAnnouncer $announcer,
        private ModuleGate $gate,
        private OrderReservations $reservations,
        private SettingsStore $settings,
    ) {}

    public function reverse(ProductionOrder $order, Completion $completion, string $operationKey, string $reason, ?int $actorId): Completion
    {
        Gate::authorize('manufacturing.orders.manage');

        $this->gate->assert(ProductionOrderWriter::FLAG);
        $key = trim($operationKey);

        if (preg_match('/^[A-Za-z0-9_.:-]{8,64}$/', $key) !== 1) {
            throw InvalidProduction::invalidOperationKey();
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw InvalidProduction::closeReasonRequired();
        }

        $replay = $this->replay($order, $completion, $key, $reason);

        if ($replay !== null) {
            return $replay;
        }

        try {
            return $this->book($order, $completion, $key, $reason, $actorId);
        } catch (UniqueConstraintViolationException) {
            return $this->replay($order, $completion, $key, $reason) ?? throw InvalidProduction::operationKeyReused();
        }
    }

    private function book(ProductionOrder $order, Completion $completion, string $key, string $reason, ?int $actorId): Completion
    {
        return DB::transaction(function () use ($order, $completion, $key, $reason, $actorId): Completion {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $original = Completion::query()->whereKey($completion->id)->lockForUpdate()->firstOrFail();
            $replay = $this->replay($locked, $original, $key, $reason);

            if ($replay !== null) {
                return $replay;
            }

            if ($original->order_id !== $locked->id || $original->type !== 'completion') {
                throw InvalidProduction::notReversible();
            }

            if (Completion::query()->where('reverses_id', $original->id)->exists()) {
                throw InvalidProduction::alreadyReversed();
            }

            $reversal = new Completion;
            $reversal->fill([
                'order_id' => $locked->id,
                'sequence' => (int) Completion::query()->where('order_id', $locked->id)->max('sequence') + 1,
                'type' => 'reversal',
                'reverses_id' => $original->id,
                'good_quantity' => $original->good_quantity,
                'scrap_quantity' => $original->scrap_quantity,
                'lot_number' => $original->lot_number,
                'expires_on' => $original->expires_on?->toDateString(),
                'operation_key' => $key,
                'reason' => mb_substr($reason, 0, 500),
                'currency_code' => $original->currency_code,
                'material_cost' => -$original->material_cost,
                'labor_cost' => -$original->labor_cost,
                'overhead_cost' => -$original->overhead_cost,
                'by_product_credit' => -$original->by_product_credit,
                'unit_cost' => $original->unit_cost,
                'cost_source' => $original->cost_source,
                'cost_rule_version' => $original->cost_rule_version,
                'cost_incomplete' => $original->cost_incomplete,
                'actor_id' => $actorId,
                'occurred_at' => now(),
            ]);
            $reversal->save();

            $lines = CompletionLine::query()->where('completion_id', $original->id)->with('lots')->orderBy('product_id')->orderBy('id')->get();
            $movementIds = [];
            $consumedBack = [];

            foreach ($lines as $line) {
                $quantity = Quantity::toMillis(ltrim($line->quantity, '-'));
                $negative = str_starts_with($line->quantity, '-');
                $lots = array_values(array_map(static fn (CompletionLineLot $lot): StockLotQuantity => new StockLotQuantity($lot->lot_number, $lot->expires_on?->toDateString(), Quantity::fromMillis(Quantity::toMillis(ltrim($lot->quantity, '-')))), $line->lots->all()));
                $movement = $this->record($locked, $line->product_id, ($negative ? '' : '-').Quantity::fromMillis($quantity), $reversal, $lots);
                $copy = CompletionLine::query()->create([
                    'completion_id' => $reversal->id,
                    'kind' => $line->kind,
                    'product_id' => $line->product_id,
                    'quantity' => $movement->quantity,
                    'order_component_id' => $line->order_component_id,
                    'stock_movement_id' => $movement->id,
                    'substitute' => $line->substitute,
                    'equivalent_quantity' => $line->equivalent_quantity,
                ]);

                foreach ($movement->lots as $lot) {
                    CompletionLineLot::query()->create(['completion_line_id' => $copy->id, 'lot_number' => $lot->lotNumber, 'expires_on' => $lot->expiresOn, 'quantity' => $lot->quantity]);
                }

                if ($line->kind === 'consumption' && $line->order_component_id !== null) {
                    $consumedBack[$line->order_component_id] = ($consumedBack[$line->order_component_id] ?? 0) + Quantity::toMillis($line->equivalent_quantity ?? ltrim($line->quantity, '-'));
                }

                $movementIds[] = $movement->id;
            }

            foreach ($consumedBack as $componentId => $millis) {
                $component = ProductionOrderComponent::query()->whereKey($componentId)->lockForUpdate()->firstOrFail();
                $component->consumed_quantity = Quantity::fromMillis(max(0, Quantity::toMillis($component->consumed_quantity) - $millis));
                $component->save();
            }

            $completed = max(0, Quantity::toMillis($locked->completed_quantity) - Quantity::toMillis($original->good_quantity));
            $previous = $locked->status;
            $locked->completed_quantity = Quantity::fromMillis($completed);
            $locked->scrapped_quantity = Quantity::fromMillis(max(0, Quantity::toMillis($locked->scrapped_quantity) - Quantity::toMillis($original->scrap_quantity)));
            $locked->actor_id = $actorId;
            OrderCostTotals::apply($locked, $reversal);

            if ($previous === ProductionOrderStatus::PartiallyCompleted && $completed === 0) {
                $locked->status = ProductionOrderStatus::InProgress;
            }

            $locked->save();
            $this->reservations->sync($locked);
            $this->announcer->changed('updated', $locked, $previous, $actorId);
            $this->announce($locked, $reversal, $original, $movementIds, $actorId);

            return $reversal->load('lines.lots');
        });
    }

    private function replay(ProductionOrder $order, Completion $completion, string $key, string $reason): ?Completion
    {
        $existing = Completion::query()->where('operation_key', $key)->first();

        if ($existing === null) {
            return null;
        }

        if ($existing->order_id !== $order->id || $existing->reverses_id !== $completion->id || $existing->reason !== mb_substr($reason, 0, 500)) {
            throw InvalidProduction::operationKeyReused();
        }

        return $existing->load('lines.lots');
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function record(ProductionOrder $order, int $productId, string $quantity, Completion $reversal, array $lots): StockMovementData
    {
        try {
            return $this->ledger->record(new StockMovementInput(
                locationId: $order->location_id,
                productId: $productId,
                quantity: $quantity,
                reason: StockMovementReason::ProductionReversal,
                note: ProductionOrder::label($order->number),
                actorId: $reversal->actor_id,
                lots: $lots,
                allowNegativeProduction: $this->settings->current()->allowNegativeStock,
                sourceType: CompletionWriter::SOURCE_TYPE,
                sourceId: $reversal->id,
            ));
        } catch (InsufficientStock|InsufficientLotStock|InvalidStockLot $exception) {
            throw InvalidProduction::insufficientComponents([(string) $productId => 'insufficient']);
        } catch (InactiveLocation) {
            throw InvalidProduction::inactiveLocation();
        } catch (ProductNotInCatalog) {
            throw InvalidProduction::inactiveProduct((string) $productId);
        } catch (StockQuantityOverflow) {
            throw InvalidProduction::amountTooLarge();
        } catch (InvalidStockMovement) {
            throw InvalidProduction::notReversible();
        }
    }

    /**
     * @param  list<int>  $movementIds
     */
    private function announce(ProductionOrder $order, Completion $reversal, Completion $original, array $movementIds, ?int $actorId): void
    {
        $event = new ProductionReversed(
            $order->tenant_id,
            $reversal->id,
            $original->id,
            $order->id,
            $order->product_id,
            $order->location_id,
            $reversal->good_quantity,
            $reversal->scrap_quantity,
            $movementIds,
            $actorId,
            now()->toImmutable(),
        );

        DB::connection()->afterCommit(static function () use ($event): void {
            event($event);
        });
    }
}
