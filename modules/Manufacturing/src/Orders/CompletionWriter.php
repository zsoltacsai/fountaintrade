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
use FountainTrade\Manufacturing\Costing\BookedCosts;
use FountainTrade\Manufacturing\Costing\CostCalculator;
use FountainTrade\Manufacturing\Costing\OrderCostTotals;
use FountainTrade\Manufacturing\Events\MaterialShortageDetected;
use FountainTrade\Manufacturing\Events\ProductionCompleted;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLineSubstitute;
use FountainTrade\Manufacturing\Models\BomOutput;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\CompletionLine;
use FountainTrade\Manufacturing\Models\CompletionLineLot;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Shortages\EloquentMaterialRequirements;
use FountainTrade\Manufacturing\Support\ByProductQuantity;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\Requirement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class CompletionWriter
{
    public const string SOURCE_TYPE = 'manufacturing.completion';

    public const string COSTING_FLAG = 'manufacturing.costing';

    private const int BY_PRODUCT_OVERRIDE_FACTOR = 10;

    private const int BY_PRODUCT_OVERRIDE_FLOOR_MILLIS = 1000;

    public function __construct(
        private StockLedger $ledger,
        private SettingsStore $settings,
        private OrderAnnouncer $announcer,
        private ModuleGate $gate,
        private CostCalculator $costs,
        private OrderReservations $reservations,
    ) {}

    public function complete(ProductionOrder $order, CompletionInput $input, ?int $actorId): Completion
    {
        Gate::authorize('manufacturing.orders.complete');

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

        $fingerprint = $this->fingerprint($input, $good, $scrap, $lotNumber, $expiresOn);
        $replay = $this->replay($order, $key, $good, $scrap, $lotNumber, $expiresOn, $fingerprint);

        if ($replay !== null) {
            return $replay;
        }

        try {
            return $this->book($order, $input, $key, $good, $scrap, $lotNumber, $expiresOn, $fingerprint, $actorId);
        } catch (UniqueConstraintViolationException) {
            return $this->replay($order, $key, $good, $scrap, $lotNumber, $expiresOn, $fingerprint) ?? throw InvalidProduction::operationKeyReused();
        } catch (InvalidProduction $exception) {
            $this->reportShortages($order, $exception, $actorId);

            throw $exception;
        }
    }

    private function reportShortages(ProductionOrder $order, InvalidProduction $exception, ?int $actorId): void
    {
        if ($exception->reason !== 'insufficient_components' || ! $this->gate->enabled(EloquentMaterialRequirements::FLAG)) {
            return;
        }

        foreach ($exception->context as $productId => $figures) {
            $parts = explode('/', (string) $figures);

            if (count($parts) !== 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1])) {
                continue;
            }

            $missing = Quantity::toMillis($parts[0]) - Quantity::toMillis($parts[1]);

            if ($missing > 0) {
                $event = new MaterialShortageDetected($order->tenant_id, $order->id, (int) $productId, $order->location_id, Quantity::fromMillis($missing), $actorId, now()->toImmutable());
                DB::connection()->afterCommit(static fn () => event($event));
            }
        }
    }

    private function book(ProductionOrder $order, CompletionInput $input, string $key, int $good, int $scrap, ?string $lotNumber, ?string $expiresOn, string $fingerprint, ?int $actorId): Completion
    {
        return DB::transaction(function () use ($order, $input, $key, $good, $scrap, $lotNumber, $expiresOn, $fingerprint, $actorId): Completion {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $replay = $this->replay($locked, $key, $good, $scrap, $lotNumber, $expiresOn, $fingerprint);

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
            $plan = $this->plan(array_values($components->all()), $this->consumption(array_values($components->all()), $processed, $planned), $input->substitutions);
            $byProducts = $good > 0 ? $this->byProducts($locked, $good, $input->byProducts) : [];
            if (! $this->settings->current()->allowNegativeStock) {
                $this->assertAvailable($locked, $plan);
            }
            $costs = $this->gate->enabled(self::COSTING_FLAG) ? $this->costs->forCompletion(
                $locked->bom_id === null ? null : Bom::query()->find($locked->bom_id),
                array_map(static fn (array $item): array => ['product_id' => $item['product_id'], 'quantity' => $item['quantity']], $plan),
                $byProducts,
                $good,
                $scrap,
                $this->bookedCosts($locked),
            ) : null;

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
                'request_fingerprint' => $fingerprint,
                'actor_id' => $actorId,
                'occurred_at' => now(),
            ] + ($costs === null ? [] : [
                'currency_code' => $costs->currencyCode,
                'material_cost' => $costs->material,
                'labor_cost' => $costs->labor,
                'overhead_cost' => $costs->overhead,
                'by_product_credit' => $costs->byProductCredit,
                'unit_cost' => $costs->unitCost,
                'cost_source' => $costs->source,
                'cost_rule_version' => $costs->ruleVersion,
                'cost_incomplete' => $costs->incomplete,
            ]));
            $completion->save();

            $movementIds = [];

            foreach ($plan as $item) {
                $movement = $this->record($locked, $item['product_id'], '-'.Quantity::fromMillis($item['quantity']), StockMovementReason::ProductionConsumption, $completion, [], $this->settings->current()->allowNegativeStock);
                $this->line($completion, 'consumption', $item['product_id'], $movement, $item['component']->id, $item['substitute'] ? Quantity::fromMillis($item['equivalent']) : null);
                $component = $item['component'];
                $component->consumed_quantity = Quantity::fromMillis(Quantity::toMillis($component->consumed_quantity) + $item['equivalent']);
                $component->save();
                $movementIds[] = $movement->id;
            }

            if ($good > 0) {
                $lots = $lotNumber === null ? [] : [new StockLotQuantity($lotNumber, $expiresOn, Quantity::fromMillis($good))];
                $movement = $this->record($locked, $locked->product_id, Quantity::fromMillis($good), StockMovementReason::ProductionOutput, $completion, $lots);
                $this->line($completion, 'output', $locked->product_id, $movement, null);
                $movementIds[] = $movement->id;
            }

            foreach ($byProducts as $productId => $quantity) {
                $movement = $this->record($locked, $productId, Quantity::fromMillis($quantity), StockMovementReason::ProductionOutput, $completion, []);
                $this->line($completion, 'by_product', $productId, $movement, null);
                $movementIds[] = $movement->id;
            }

            $completed = Quantity::toMillis($locked->completed_quantity) + $good;
            $locked->completed_quantity = Quantity::fromMillis($completed);
            $locked->scrapped_quantity = Quantity::fromMillis(Quantity::toMillis($locked->scrapped_quantity) + $scrap);
            $locked->actor_id = $actorId;
            OrderCostTotals::apply($locked, $completion);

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
            $this->reservations->sync($locked);
            $this->announcer->changed($action, $locked, $previous, $actorId);
            $this->announce($locked, $completion, $movementIds, $actorId);

            return $completion->load('lines.lots');
        });
    }

    private function replay(ProductionOrder $order, string $key, int $good, int $scrap, ?string $lotNumber, ?string $expiresOn, string $fingerprint): ?Completion
    {
        $existing = Completion::query()->where('operation_key', $key)->first();

        if ($existing === null) {
            return null;
        }

        $sameContent = $existing->order_id === $order->id
            && $existing->type === 'completion'
            && Quantity::toMillis($existing->good_quantity) === $good
            && Quantity::toMillis($existing->scrap_quantity) === $scrap
            && $existing->lot_number === $lotNumber
            && ($existing->request_fingerprint === null
                ? $existing->expires_on?->toDateString() === $expiresOn
                : hash_equals($existing->request_fingerprint, $fingerprint));

        if (! $sameContent) {
            throw InvalidProduction::operationKeyReused();
        }

        return $existing->load('lines.lots');
    }

    private function fingerprint(CompletionInput $input, int $good, int $scrap, ?string $lotNumber, ?string $expiresOn): string
    {
        $substitutions = $input->substitutions;
        $byProducts = array_map(static fn (string $quantity): string => trim($quantity), $input->byProducts);
        ksort($substitutions);
        ksort($byProducts);

        return hash('sha256', json_encode([$good, $scrap, $lotNumber, $expiresOn, $substitutions, $byProducts], JSON_THROW_ON_ERROR));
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
     * @param  list<ProductionOrderComponent>  $components
     * @param  array<int, int>  $consumption
     * @param  array<int, int>  $substitutions
     * @return list<array{product_id: int, quantity: int, component: ProductionOrderComponent, substitute: bool, equivalent: int}>
     */
    private function plan(array $components, array $consumption, array $substitutions): array
    {
        $known = [];

        foreach ($components as $component) {
            $known[$component->component_product_id] = true;
        }

        foreach (array_keys($substitutions) as $productId) {
            if (! isset($known[$productId])) {
                throw InvalidProduction::invalidSubstitute();
            }
        }

        $plan = [];

        foreach ($components as $component) {
            $equivalent = $consumption[$component->id] ?? 0;

            if ($equivalent <= 0) {
                continue;
            }

            $substituteId = $substitutions[$component->component_product_id] ?? null;

            if ($substituteId === null) {
                $plan[] = ['product_id' => $component->component_product_id, 'quantity' => $equivalent, 'component' => $component, 'substitute' => false, 'equivalent' => $equivalent];

                continue;
            }

            $ratio = $component->bom_line_id === null ? null : BomLineSubstitute::query()->where('bom_line_id', $component->bom_line_id)->where('substitute_product_id', $substituteId)->value('ratio');

            if ($ratio === null) {
                throw InvalidProduction::invalidSubstitute();
            }

            $quantity = (int) bcdiv(bcadd(bcmul((string) $equivalent, (string) Quantity::ratioToTenThousandths((string) $ratio)), '9999'), '10000', 0);
            $plan[] = ['product_id' => $substituteId, 'quantity' => $quantity, 'component' => $component, 'substitute' => true, 'equivalent' => $equivalent];
        }

        usort($plan, static fn (array $left, array $right): int => $left['product_id'] <=> $right['product_id']);

        return $plan;
    }

    /**
     * @param  array<int, string>  $overrides
     * @return array<int, int>
     */
    private function byProducts(ProductionOrder $order, int $good, array $overrides): array
    {
        $outputs = $order->bom_id === null ? collect() : BomOutput::query()->where('bom_id', $order->bom_id)->orderBy('product_id')->get();
        $bom = $order->bom_id === null ? null : Bom::query()->find($order->bom_id);
        $allowed = [];

        foreach ($outputs as $output) {
            $allowed[$output->product_id] = $output;
        }

        foreach (array_keys($overrides) as $productId) {
            if (! isset($allowed[$productId])) {
                throw InvalidProduction::invalidByProduct();
            }
        }

        $cumulativeGood = Quantity::toMillis($order->completed_quantity) + $good;
        $received = $this->receivedByProducts($order);
        $result = [];

        foreach ($allowed as $productId => $output) {
            $expected = $bom === null ? 0 : max(0, ByProductQuantity::cumulativeMillis($output, $bom, $cumulativeGood) - ($received[$productId] ?? 0));
            $quantity = $expected;

            if (isset($overrides[$productId])) {
                $quantity = Quantity::toMillis($overrides[$productId]);

                if ($quantity > max($expected * self::BY_PRODUCT_OVERRIDE_FACTOR, self::BY_PRODUCT_OVERRIDE_FLOOR_MILLIS)) {
                    throw InvalidProduction::invalidByProduct();
                }
            }

            if ($quantity > 0) {
                $result[$productId] = $quantity;
            }
        }

        return $result;
    }

    private function bookedCosts(ProductionOrder $order): BookedCosts
    {
        $costed = 0;
        $uncosted = false;
        $booked = false;
        $reversed = Completion::query()->whereNotNull('reverses_id')->select('reverses_id');

        foreach (Completion::query()->where('order_id', $order->id)->where('type', 'completion')->whereNotIn('id', $reversed)->get(['good_quantity', 'scrap_quantity', 'currency_code']) as $completion) {
            if ($completion->currency_code === null) {
                $uncosted = true;

                continue;
            }

            $costed += Quantity::toMillis($completion->good_quantity) + Quantity::toMillis($completion->scrap_quantity);
            $booked = true;
        }

        $uncosted = $uncosted || ($booked && $order->labor_rate_snapshot === null);

        return new BookedCosts(
            $costed,
            $order->material_cost,
            $order->labor_cost,
            $order->overhead_cost,
            $order->by_product_credit,
            $this->receivedByProducts($order),
            $order->labor_rate_snapshot,
            $order->overhead_rate_snapshot,
            $uncosted,
        );
    }

    /**
     * @return array<int, int>
     */
    private function receivedByProducts(ProductionOrder $order): array
    {
        $received = [];
        $lines = CompletionLine::query()
            ->where('kind', 'by_product')
            ->whereIn('completion_id', Completion::query()->where('order_id', $order->id)->select('id'))
            ->get(['product_id', 'quantity']);

        foreach ($lines as $line) {
            $received[$line->product_id] = ($received[$line->product_id] ?? 0) + Quantity::toMillis(ltrim($line->quantity, '-')) * (str_starts_with($line->quantity, '-') ? -1 : 1);
        }

        return $received;
    }

    /**
     * @param  list<array{product_id: int, quantity: int, component: ProductionOrderComponent, substitute: bool, equivalent: int}>  $plan
     */
    private function assertAvailable(ProductionOrder $order, array $plan): void
    {
        $needed = [];

        foreach ($plan as $item) {
            $needed[$item['product_id']] = ($needed[$item['product_id']] ?? 0) + $item['quantity'];
        }

        $shortages = [];

        foreach ($needed as $productId => $quantity) {
            $level = $this->ledger->level($order->location_id, $productId);
            $available = $level === null ? 0 : Quantity::toMillis($level->quantity);

            if ($quantity > $available) {
                $shortages[(string) $productId] = Quantity::fromMillis($quantity).'/'.Quantity::fromMillis($available);
            }
        }

        if ($shortages !== []) {
            throw InvalidProduction::insufficientComponents($shortages);
        }
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function record(ProductionOrder $order, int $productId, string $quantity, StockMovementReason $reason, Completion $completion, array $lots, bool $allowNegativeProduction = false): StockMovementData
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
                allowNegativeProduction: $allowNegativeProduction,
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
            throw InvalidProduction::invalidCompletion();
        }
    }

    private function line(Completion $completion, string $kind, int $productId, StockMovementData $movement, ?int $componentId, ?string $equivalent = null): void
    {
        $line = CompletionLine::query()->create([
            'completion_id' => $completion->id,
            'kind' => $kind,
            'product_id' => $productId,
            'quantity' => $movement->quantity,
            'order_component_id' => $componentId,
            'stock_movement_id' => $movement->id,
            'substitute' => $equivalent !== null,
            'equivalent_quantity' => $equivalent,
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
