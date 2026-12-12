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
use FountainTrade\Manufacturing\Events\ProductionCompleted;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\CompletionLine;
use FountainTrade\Manufacturing\Models\CompletionLineLot;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\Requirement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class CompletionWriter
{
    public const string SOURCE_TYPE = 'manufacturing.completion';

    public function __construct(
        private StockLedger $ledger,
        private SettingsStore $settings,
        private OrderAnnouncer $announcer,
        private ModuleGate $gate,
    ) {}

    public function complete(ProductionOrder $order, CompletionInput $input, ?int $actorId): Completion
    {
        $this->gate->assert(ProductionOrderWriter::FLAG);

        $key = $this->operationKey($input->operationKey);
        $good = Quantity::toMillis($input->goodQuantity);
        $scrap = Quantity::toMillis($input->scrapQuantity);

        if ($good + $scrap <= 0) {
            throw InvalidProduction::invalidCompletion();
        }

        $lotNumber = $this->text($input->lotNumber, 64);
        $expiresOn = $this->date($input->expiresOn);

        if ($good <= 0 && ($lotNumber !== null || $expiresOn !== null)) {
            throw InvalidProduction::invalidCompletion();
        }

        $replay = $this->replay($order, $key);

        if ($replay !== null) {
            return $replay;
        }

        try {
            return $this->book($order, $key, $good, $scrap, $lotNumber, $expiresOn, $actorId);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->replay($order, $key) ?? throw InvalidProduction::operationKeyReused();
        }
    }

    private function book(ProductionOrder $order, string $key, int $good, int $scrap, ?string $lotNumber, ?string $expiresOn, ?int $actorId): Completion
    {
        return DB::transaction(function () use ($order, $key, $good, $scrap, $lotNumber, $expiresOn, $actorId): Completion {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $replay = $this->replay($locked, $key);

            if ($replay !== null) {
                return $replay;
            }

            $previous = $locked->status;

            if (! in_array($previous, [ProductionOrderStatus::Released, ProductionOrderStatus::InProgress, ProductionOrderStatus::PartiallyCompleted], true)) {
                throw InvalidProduction::invalidOrderTransition();
            }

            $planned = Quantity::toMillis($locked->planned_quantity);
            $processed = Quantity::toMillis($locked->completed_quantity) + Quantity::toMillis($locked->scrapped_quantity) + $good + $scrap;
            $allowed = intdiv($planned * (10_000 + $this->settings->current()->overCompletionBasisPoints), 10_000);

            if ($processed > $allowed) {
                throw InvalidProduction::overCompletion();
            }

            $components = ProductionOrderComponent::query()->where('order_id', $locked->id)->orderBy('component_product_id')->lockForUpdate()->get();
            $consumption = $this->consumption(array_values($components->all()), $processed, $planned);
            $this->assertAvailable($locked, $consumption);

            $completion = new Completion;
            $completion->fill([
                'order_id' => $locked->id,
                'sequence' => (int) Completion::query()->where('order_id', $locked->id)->max('sequence') + 1,
                'type' => 'completion',
                'good_quantity' => Quantity::fromMillis($good),
                'scrap_quantity' => Quantity::fromMillis($scrap),
                'lot_number' => $lotNumber,
                'expires_on' => $expiresOn,
                'operation_key' => $key,
                'actor_id' => $actorId,
                'occurred_at' => now(),
            ]);
            $completion->save();

            $movementIds = [];

            foreach ($components as $component) {
                $quantity = $consumption[$component->id] ?? 0;

                if ($quantity <= 0) {
                    continue;
                }

                $movement = $this->record($locked, $component->component_product_id, '-'.Quantity::fromMillis($quantity), StockMovementReason::ProductionConsumption, $completion, []);
                $this->line($completion, 'consumption', $component->component_product_id, $movement, $component->id);
                $component->consumed_quantity = Quantity::fromMillis(Quantity::toMillis($component->consumed_quantity) + $quantity);
                $component->save();
                $movementIds[] = $movement->id;
            }

            if ($good > 0) {
                $lots = $lotNumber === null ? [] : [new StockLotQuantity($lotNumber, $expiresOn, Quantity::fromMillis($good))];
                $movement = $this->record($locked, $locked->product_id, Quantity::fromMillis($good), StockMovementReason::ProductionOutput, $completion, $lots);
                $this->line($completion, 'output', $locked->product_id, $movement, null);
                $movementIds[] = $movement->id;
            }

            $completed = Quantity::toMillis($locked->completed_quantity) + $good;
            $locked->completed_quantity = Quantity::fromMillis($completed);
            $locked->scrapped_quantity = Quantity::fromMillis(Quantity::toMillis($locked->scrapped_quantity) + $scrap);
            $locked->actor_id = $actorId;

            if ($locked->started_at === null) {
                $locked->setAttribute('started_at', now());
            }

            if ($completed >= $planned) {
                $locked->status = ProductionOrderStatus::Closed;
                $locked->setAttribute('closed_at', now());
                $action = 'closed';
            } else {
                $locked->status = $completed > 0 ? ProductionOrderStatus::PartiallyCompleted : ProductionOrderStatus::InProgress;
                $action = $previous === ProductionOrderStatus::Released ? 'started' : 'updated';
            }

            $locked->save();
            $this->announcer->changed($action, $locked, $previous, $actorId);
            $this->announce($locked, $completion, $movementIds, $actorId);

            return $completion->load('lines.lots');
        });
    }

    private function replay(ProductionOrder $order, string $key): ?Completion
    {
        $existing = Completion::query()->where('operation_key', $key)->first();

        if ($existing === null) {
            return null;
        }

        if ($existing->order_id !== $order->id) {
            throw InvalidProduction::operationKeyReused();
        }

        return $existing->load('lines.lots');
    }

    /**
     * @param  list<ProductionOrderComponent>  $components
     * @return array<int, int>
     */
    private function consumption(array $components, int $processed, int $planned): array
    {
        $result = [];

        foreach ($components as $component) {
            $target = Requirement::proratedMillis(Quantity::toMillis($component->required_quantity), $processed, $planned);
            $result[$component->id] = max(0, $target - Quantity::toMillis($component->consumed_quantity));
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $consumption
     */
    private function assertAvailable(ProductionOrder $order, array $consumption): void
    {
        $onHand = [];

        foreach ($this->ledger->levelsAt($order->location_id) as $level) {
            $onHand[$level->productId] = Quantity::toMillis($level->quantity);
        }

        $shortages = [];

        foreach (ProductionOrderComponent::query()->where('order_id', $order->id)->orderBy('component_product_id')->get() as $component) {
            $needed = $consumption[$component->id] ?? 0;
            $available = $onHand[$component->component_product_id] ?? 0;

            if ($needed > $available) {
                $shortages[(string) $component->component_product_id] = Quantity::fromMillis($needed).'/'.Quantity::fromMillis($available);
            }
        }

        if ($shortages !== []) {
            throw InvalidProduction::insufficientComponents($shortages);
        }
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function record(ProductionOrder $order, int $productId, string $quantity, StockMovementReason $reason, Completion $completion, array $lots): StockMovementData
    {
        try {
            return $this->ledger->record(new StockMovementInput(
                locationId: $order->location_id,
                productId: $productId,
                quantity: $quantity,
                reason: $reason,
                note: ProductionOrder::label($order->number),
                actorId: $completion->actor_id,
                lots: $lots,
                sourceType: self::SOURCE_TYPE,
                sourceId: $completion->id,
            ));
        } catch (InsufficientStock|InsufficientLotStock|InvalidStockLot $exception) {
            throw InvalidProduction::insufficientComponents([(string) $productId => $exception->getMessage()]);
        } catch (InactiveLocation) {
            throw InvalidProduction::inactiveLocation();
        } catch (ProductNotInCatalog) {
            throw InvalidProduction::inactiveProduct((string) $productId);
        } catch (StockQuantityOverflow) {
            throw InvalidProduction::amountTooLarge();
        } catch (InvalidStockMovement) {
            throw InvalidProduction::invalidCompletion();
        }
    }

    private function line(Completion $completion, string $kind, int $productId, StockMovementData $movement, ?int $componentId): void
    {
        $line = CompletionLine::query()->create([
            'completion_id' => $completion->id,
            'kind' => $kind,
            'product_id' => $productId,
            'quantity' => $movement->quantity,
            'order_component_id' => $componentId,
            'stock_movement_id' => $movement->id,
        ]);

        foreach ($movement->lots as $lot) {
            CompletionLineLot::query()->create([
                'completion_line_id' => $line->id,
                'lot_number' => $lot->lotNumber,
                'expires_on' => $lot->expiresOn,
                'quantity' => $lot->quantity,
            ]);
        }
    }

    /**
     * @param  list<int>  $movementIds
     */
    private function announce(ProductionOrder $order, Completion $completion, array $movementIds, ?int $actorId): void
    {
        $event = new ProductionCompleted(
            $order->tenant_id,
            $completion->id,
            $order->id,
            $order->product_id,
            $order->location_id,
            $completion->good_quantity,
            $completion->scrap_quantity,
            $movementIds,
            $actorId,
            now()->toImmutable(),
        );

        DB::connection()->afterCommit(static function () use ($event): void {
            event($event);
        });
    }

    private function operationKey(string $value): string
    {
        $key = trim($value);

        if (preg_match('/^[A-Za-z0-9_.:-]{8,64}$/', $key) !== 1) {
            throw InvalidProduction::invalidOperationKey();
        }

        return $key;
    }

    private function text(?string $value, int $max): ?string
    {
        $trimmed = $value === null ? null : trim($value);

        return $trimmed === null || $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }

    private function date(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        if ($date === false || $date->format('Y-m-d') !== trim($value)) {
            throw InvalidProduction::invalidCompletion();
        }

        return $date->format('Y-m-d');
    }
}
