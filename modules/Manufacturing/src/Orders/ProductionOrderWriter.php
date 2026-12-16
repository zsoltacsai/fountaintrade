<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Contracts\BomStatus;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Events\MaterialShortageDetected;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLine;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Routing\RoutingWriter;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Shortages\EloquentMaterialRequirements;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\Requirement;
use FountainTrade\Manufacturing\Support\TenantClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class ProductionOrderWriter
{
    public const string FLAG = 'manufacturing.orders';

    public function __construct(
        private ProductCatalog $products,
        private LocationDirectory $locations,
        private OrderNumbers $numbers,
        private ModuleGate $gate,
        private OrderAnnouncer $announcer,
        private OrderAvailability $availability,
        private RoutingWriter $routing,
        private SettingsStore $settings,
        private TenantClock $clock,
        private OrderReservations $reservations,
    ) {}

    public function create(OrderInput $input, ?int $actorId): ProductionOrder
    {
        Gate::authorize('manufacturing.orders.manage');

        $this->gate->assert(self::FLAG);

        $planned = $this->validate($input);

        return DB::transaction(function () use ($input, $planned, $actorId): ProductionOrder {
            $order = new ProductionOrder;
            $order->fill([
                'number' => $this->numbers->next(),
                'status' => ProductionOrderStatus::Planned,
                'product_id' => $input->productId,
                'location_id' => $input->locationId,
                'planned_quantity' => Quantity::fromMillis($planned),
                'completed_quantity' => Quantity::fromMillis(0),
                'scrapped_quantity' => Quantity::fromMillis(0),
                'due_on' => $this->date($input->dueOn),
                'note' => $this->text($input->note, 500),
                'actor_id' => $actorId,
            ]);
            $order->save();
            $this->announcer->changed('created', $order, null, $actorId);

            return $order->load('components');
        });
    }

    public function update(ProductionOrder $order, OrderInput $input, ?int $actorId): ProductionOrder
    {
        Gate::authorize('manufacturing.orders.manage');

        $this->gate->assert(self::FLAG);

        $planned = $this->validate($input);

        return DB::transaction(function () use ($order, $input, $planned, $actorId): ProductionOrder {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ProductionOrderStatus::Planned) {
                throw InvalidProduction::orderNotEditable();
            }

            $locked->fill([
                'product_id' => $input->productId,
                'location_id' => $input->locationId,
                'planned_quantity' => Quantity::fromMillis($planned),
                'due_on' => $this->date($input->dueOn),
                'note' => $this->text($input->note, 500),
                'actor_id' => $actorId,
            ]);
            $locked->save();
            $this->announcer->changed('updated', $locked, ProductionOrderStatus::Planned, $actorId);

            return $locked->load('components');
        });
    }

    public function release(ProductionOrder $order, ?int $actorId, ?CarbonImmutable $on = null): ProductionOrder
    {
        Gate::authorize('manufacturing.orders.manage');

        $this->gate->assert(self::FLAG);

        return DB::transaction(function () use ($order, $actorId, $on): ProductionOrder {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ProductionOrderStatus::Released) {
                return $locked->load('components');
            }

            if ($locked->status !== ProductionOrderStatus::Planned) {
                throw InvalidProduction::invalidOrderTransition();
            }

            $day = ($on ?? $this->clock->today())->toDateString();
            $bom = Bom::query()
                ->where('product_id', $locked->product_id)
                ->where('status', BomStatus::Active->value)
                ->whereDate('valid_from', '<=', $day)
                ->where(static fn ($query) => $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day))
                ->orderByDesc('valid_from')
                ->orderByDesc('version')
                ->with('lines')
                ->first();

            if ($bom === null || $bom->lines->isEmpty()) {
                throw InvalidProduction::noActiveBom();
            }

            $this->assertUsable($locked->product_id, $locked->location_id, array_values(array_map(static fn (BomLine $line): int => $line->component_product_id, $bom->lines->all())));

            $planned = Quantity::toMillis($locked->planned_quantity);
            $output = Quantity::toMillis($bom->output_quantity);
            $rows = [];

            foreach ($bom->lines as $line) {
                $rows[] = [
                    'order_id' => $locked->id,
                    'line_no' => $line->line_no,
                    'component_product_id' => $line->component_product_id,
                    'required_quantity' => Quantity::fromMillis(Requirement::grossMillis(Quantity::toMillis($line->quantity), $planned, $output, $line->loss_basis_points)),
                    'loss_basis_points' => $line->loss_basis_points,
                    'bom_line_id' => $line->id,
                ];
            }

            ProductionOrderComponent::query()->where('order_id', $locked->id)->delete();

            foreach ($rows as $row) {
                ProductionOrderComponent::query()->create($row);
            }

            $locked->fill([
                'status' => ProductionOrderStatus::Released,
                'bom_id' => $bom->id,
                'bom_version' => $bom->version,
                'labor_rate_snapshot' => $this->settings->current()->laborRatePerHour,
                'overhead_rate_snapshot' => $this->settings->current()->overheadRatePerHour,
                'actor_id' => $actorId,
            ]);
            $locked->setAttribute('released_at', now());
            $locked->save();
            $this->reservations->sync($locked);
            $this->routing->snapshotForOrder($locked, $bom->id);
            $this->announcer->changed('released', $locked, ProductionOrderStatus::Planned, $actorId);
            $this->reportShortages($locked->load('components'), $actorId);

            return $locked;
        });
    }

    public function start(ProductionOrder $order, ?int $actorId): ProductionOrder
    {
        Gate::authorize('manufacturing.orders.complete');

        $this->gate->assert(self::FLAG);

        return DB::transaction(function () use ($order, $actorId): ProductionOrder {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [ProductionOrderStatus::InProgress, ProductionOrderStatus::PartiallyCompleted], true)) {
                return $locked->load('components');
            }

            if ($locked->status !== ProductionOrderStatus::Released) {
                throw InvalidProduction::invalidOrderTransition();
            }

            $locked->fill(['status' => ProductionOrderStatus::InProgress, 'actor_id' => $actorId]);
            $locked->setAttribute('started_at', now());
            $locked->save();
            $this->announcer->changed('started', $locked, ProductionOrderStatus::Released, $actorId);

            return $locked->load('components');
        });
    }

    public function close(ProductionOrder $order, string $reason, ?int $actorId): ProductionOrder
    {
        Gate::authorize('manufacturing.orders.manage');

        $this->gate->assert(self::FLAG);

        $reason = $this->text($reason, 500);

        if ($reason === null) {
            throw InvalidProduction::closeReasonRequired();
        }

        return DB::transaction(function () use ($order, $reason, $actorId): ProductionOrder {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ProductionOrderStatus::Closed) {
                return $locked->load('components');
            }

            if (! in_array($locked->status, [ProductionOrderStatus::InProgress, ProductionOrderStatus::PartiallyCompleted], true)) {
                throw InvalidProduction::invalidOrderTransition();
            }

            $previous = $locked->status;
            $locked->fill(['status' => ProductionOrderStatus::Closed, 'close_reason' => $reason, 'actor_id' => $actorId]);
            $locked->setAttribute('closed_at', now());
            $locked->save();
            $this->reservations->sync($locked);
            $this->announcer->changed('closed', $locked, $previous, $actorId);

            return $locked->load('components');
        });
    }

    private function reportShortages(ProductionOrder $order, ?int $actorId): void
    {
        if (! $this->gate->enabled(EloquentMaterialRequirements::FLAG)) {
            return;
        }

        foreach ($this->availability->for($order) as $productId => $row) {
            if (Quantity::toMillis($row['shortage']) <= 0) {
                continue;
            }

            $event = new MaterialShortageDetected($order->tenant_id, $order->id, $productId, $order->location_id, $row['shortage'], $actorId, now()->toImmutable());
            DB::connection()->afterCommit(static function () use ($event): void {
                event($event);
            });
        }
    }

    public function cancel(ProductionOrder $order, string $reason, ?int $actorId): ProductionOrder
    {
        Gate::authorize('manufacturing.orders.manage');

        $this->gate->assert(self::FLAG);

        $reason = $this->text($reason, 500);

        if ($reason === null) {
            throw InvalidProduction::closeReasonRequired();
        }

        return DB::transaction(function () use ($order, $reason, $actorId): ProductionOrder {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ProductionOrderStatus::Cancelled) {
                return $locked->load('components');
            }

            if (! in_array($locked->status, [ProductionOrderStatus::Planned, ProductionOrderStatus::Released], true)) {
                throw InvalidProduction::invalidOrderTransition();
            }

            $previous = $locked->status;
            $locked->fill(['status' => ProductionOrderStatus::Cancelled, 'close_reason' => $reason, 'actor_id' => $actorId]);
            $locked->setAttribute('cancelled_at', now());
            $locked->save();
            $this->reservations->sync($locked);
            $this->announcer->changed('cancelled', $locked, $previous, $actorId);

            return $locked->load('components');
        });
    }

    private function validate(OrderInput $input): int
    {
        $planned = Quantity::toMillis($input->plannedQuantity);

        if ($planned <= 0) {
            throw InvalidProduction::invalidQuantity($input->plannedQuantity);
        }

        $this->date($input->dueOn);
        $this->assertUsable($input->productId, $input->locationId, []);

        return $planned;
    }

    /**
     * @param  list<int>  $componentIds
     */
    private function assertUsable(int $productId, int $locationId, array $componentIds): void
    {
        $ids = array_values(array_unique([$productId, ...$componentIds]));
        $found = $this->products->findMany($ids);

        foreach ($ids as $id) {
            $product = $found[$id] ?? null;

            if (! $product instanceof ProductData) {
                throw InvalidProduction::unknownProduct((string) $id);
            }

            if ($product->archived || ! $product->active) {
                throw InvalidProduction::inactiveProduct($product->sku);
            }
        }

        $location = $this->locations->find($locationId);

        if ($location === null) {
            throw InvalidProduction::unknownLocation();
        }

        if (! $location->active) {
            throw InvalidProduction::inactiveLocation();
        }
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
            throw InvalidProduction::invalidDueDate();
        }

        return $date->format('Y-m-d');
    }
}
