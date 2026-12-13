<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Routing;

use FountainTrade\Manufacturing\Contracts\BomStatus;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Events\BomChanged;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomOperation;
use FountainTrade\Manufacturing\Models\OrderOperation;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Orders\OrderAnnouncer;
use FountainTrade\Manufacturing\Support\ModuleGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class RoutingWriter
{
    public const string FLAG = 'manufacturing.routing';

    public const int MAX_OPERATIONS = 50;

    public const int MAX_MINUTES = 100_000;

    public function __construct(private ModuleGate $gate, private OrderAnnouncer $announcer) {}

    /**
     * @param  list<OperationInput>  $operations
     * @return list<BomOperation>
     */
    public function replaceBomOperations(Bom $bom, array $operations, ?int $actorId): array
    {
        $this->gate->assert(self::FLAG);
        Gate::authorize('manufacturing.boms.manage');

        if (count($operations) > self::MAX_OPERATIONS) {
            throw InvalidProduction::invalidOperation();
        }

        $clean = [];

        foreach ($operations as $operation) {
            $name = trim($operation->name);

            if ($name === '' || mb_strlen($name) > 120 || $operation->plannedMinutes < 0 || $operation->plannedMinutes > self::MAX_MINUTES) {
                throw InvalidProduction::invalidOperation();
            }

            $clean[] = new OperationInput($name, $operation->plannedMinutes);
        }

        return DB::transaction(function () use ($bom, $clean, $actorId): array {
            $locked = Bom::query()->whereKey($bom->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BomStatus::Draft) {
                throw InvalidProduction::bomNotEditable();
            }

            BomOperation::query()->where('bom_id', $locked->id)->delete();
            $saved = [];

            foreach ($clean as $index => $operation) {
                $saved[] = BomOperation::query()->create(['bom_id' => $locked->id, 'line_no' => $index + 1, 'name' => $operation->name, 'planned_minutes' => $operation->plannedMinutes]);
            }

            $event = new BomChanged('operations_updated', $locked->tenant_id, $locked->id, $locked->product_id, $locked->version, $actorId, now()->toImmutable());
            DB::connection()->afterCommit(static function () use ($event): void {
                event($event);
            });

            return $saved;
        });
    }

    public function snapshotForOrder(ProductionOrder $order, ?int $bomId): void
    {
        if (! $this->gate->enabled(self::FLAG)) {
            return;
        }

        OrderOperation::query()->where('order_id', $order->id)->delete();

        if ($bomId === null) {
            return;
        }

        foreach (BomOperation::query()->where('bom_id', $bomId)->orderBy('line_no')->get() as $operation) {
            OrderOperation::query()->create(['order_id' => $order->id, 'line_no' => $operation->line_no, 'name' => $operation->name, 'planned_minutes' => $operation->planned_minutes, 'status' => OrderOperation::PENDING]);
        }
    }

    public function start(ProductionOrder $order, int $operationId, ?int $actorId): OrderOperation
    {
        return $this->transition($order, $operationId, $actorId, null, true);
    }

    public function finish(ProductionOrder $order, int $operationId, ?int $actualMinutes, ?int $actorId): OrderOperation
    {
        if ($actualMinutes !== null && ($actualMinutes < 0 || $actualMinutes > self::MAX_MINUTES)) {
            throw InvalidProduction::invalidOperation();
        }

        return $this->transition($order, $operationId, $actorId, $actualMinutes, false);
    }

    private function transition(ProductionOrder $order, int $operationId, ?int $actorId, ?int $actualMinutes, bool $starting): OrderOperation
    {
        $this->gate->assert(self::FLAG);
        $this->gate->assert('manufacturing.orders');
        Gate::authorize('manufacturing.orders.complete');

        return DB::transaction(function () use ($order, $operationId, $actorId, $actualMinutes, $starting): OrderOperation {
            $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ProductionOrderStatus::Released, ProductionOrderStatus::InProgress, ProductionOrderStatus::PartiallyCompleted], true)) {
                throw InvalidProduction::invalidOrderTransition();
            }

            $operation = OrderOperation::query()->where('order_id', $locked->id)->whereKey($operationId)->lockForUpdate()->first();

            if ($operation === null) {
                throw InvalidProduction::invalidOperation();
            }

            if ($starting) {
                if ($operation->status === OrderOperation::IN_PROGRESS) {
                    return $operation;
                }

                if ($operation->status !== OrderOperation::PENDING) {
                    throw InvalidProduction::invalidTransition();
                }

                $operation->fill(['status' => OrderOperation::IN_PROGRESS, 'actor_id' => $actorId]);
                $operation->setAttribute('started_at', now());
                $operation->save();
                $this->announcer->changed('operation_started', $locked, $locked->status, $actorId);

                return $operation;
            }

            if ($operation->status === OrderOperation::DONE) {
                return $operation;
            }

            if ($operation->status !== OrderOperation::IN_PROGRESS) {
                throw InvalidProduction::invalidTransition();
            }

            $finished = now();
            $elapsed = $operation->started_at === null ? 0 : min(self::MAX_MINUTES, max(0, (int) $operation->started_at->diffInMinutes($finished)));
            $operation->fill(['status' => OrderOperation::DONE, 'actual_minutes' => $actualMinutes ?? $elapsed, 'actor_id' => $actorId]);
            $operation->setAttribute('finished_at', $finished);
            $operation->save();
            $this->announcer->changed('operation_finished', $locked, $locked->status, $actorId);

            return $operation;
        });
    }
}
