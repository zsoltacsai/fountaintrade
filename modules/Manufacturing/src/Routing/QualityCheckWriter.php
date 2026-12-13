<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Routing;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\QualityCheck;
use FountainTrade\Manufacturing\Orders\OrderAnnouncer;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class QualityCheckWriter
{
    public function __construct(private ModuleGate $gate, private OrderAnnouncer $announcer) {}

    public function record(ProductionOrder $order, QualityCheckInput $input, ?int $actorId): QualityCheck
    {
        $this->gate->assert(RoutingWriter::FLAG);
        $this->gate->assert('manufacturing.orders');
        Gate::authorize('manufacturing.orders.complete');

        $key = trim($input->operationKey);

        if (preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $key) !== 1) {
            throw InvalidProduction::invalidOperationKey();
        }

        $inspected = Quantity::toMillis($input->inspectedQuantity);
        $accepted = Quantity::toMillis($input->acceptedQuantity);
        $rejected = Quantity::toMillis($input->rejectedQuantity);
        $note = $input->note === null ? null : trim($input->note);

        if ($inspected <= 0 || $accepted + $rejected !== $inspected || ($note !== null && mb_strlen($note) > 500)) {
            throw InvalidProduction::invalidQualityCheck();
        }

        $replay = $this->replay($order, $key);

        if ($replay !== null) {
            return $replay;
        }

        try {
            return DB::transaction(function () use ($order, $input, $key, $inspected, $accepted, $rejected, $note, $actorId): QualityCheck {
                $locked = ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if (in_array($locked->status, [ProductionOrderStatus::Planned, ProductionOrderStatus::Cancelled], true)) {
                    throw InvalidProduction::invalidOrderTransition();
                }

                if ($input->completionId !== null) {
                    $completion = Completion::query()->whereKey($input->completionId)->where('order_id', $locked->id)->first();

                    if ($completion === null || $completion->type !== 'completion') {
                        throw InvalidProduction::invalidQualityCheck();
                    }
                }

                $check = QualityCheck::query()->create([
                    'order_id' => $locked->id,
                    'completion_id' => $input->completionId,
                    'inspected_quantity' => Quantity::fromMillis($inspected),
                    'accepted_quantity' => Quantity::fromMillis($accepted),
                    'rejected_quantity' => Quantity::fromMillis($rejected),
                    'note' => $note === '' ? null : $note,
                    'operation_key' => $key,
                    'actor_id' => $actorId,
                    'occurred_at' => now(),
                ]);
                $this->announcer->changed('quality_checked', $locked, $locked->status, $actorId);

                return $check;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->replay($order, $key) ?? throw InvalidProduction::operationKeyReused();
        }
    }

    private function replay(ProductionOrder $order, string $key): ?QualityCheck
    {
        $existing = QualityCheck::query()->where('operation_key', $key)->first();

        if ($existing === null) {
            return null;
        }

        if ($existing->order_id !== $order->id) {
            throw InvalidProduction::operationKeyReused();
        }

        return $existing;
    }
}
