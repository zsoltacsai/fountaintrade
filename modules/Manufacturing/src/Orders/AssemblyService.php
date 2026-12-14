<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Support\Quantity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class AssemblyService
{
    public function __construct(private ProductionOrderWriter $orders, private CompletionWriter $completions) {}

    public function assemble(OrderInput $input, string $operationKey, ?string $lotNumber, ?string $expiresOn, ?int $actorId): ProductionOrder
    {
        Gate::authorize('manufacturing.orders.manage');
        Gate::authorize('manufacturing.orders.complete');

        $existing = Completion::query()->where('operation_key', trim($operationKey))->first();

        if ($existing !== null) {
            $order = ProductionOrder::query()->with('components')->findOrFail($existing->order_id);

            $sameContent = $existing->type === 'completion'
                && $order->product_id === $input->productId
                && Quantity::toMillis($order->planned_quantity) === Quantity::toMillis($input->plannedQuantity)
                && Quantity::toMillis($existing->good_quantity) === Quantity::toMillis($input->plannedQuantity)
                && $order->location_id === $input->locationId
                && $order->due_on?->toDateString() === InputNormalizer::date($input->dueOn)
                && $order->note === InputNormalizer::text($input->note, 500)
                && $existing->lot_number === InputNormalizer::text($lotNumber, 64)
                && $existing->expires_on?->toDateString() === InputNormalizer::date($expiresOn);

            if (! $sameContent) {
                throw InvalidProduction::operationKeyReused();
            }

            return $order;
        }

        return DB::transaction(function () use ($input, $operationKey, $lotNumber, $expiresOn, $actorId): ProductionOrder {
            $order = $this->orders->create($input, $actorId);
            $order = $this->orders->release($order, $actorId);
            $this->completions->complete($order, new CompletionInput($operationKey, $input->plannedQuantity, '0', $lotNumber, $expiresOn), $actorId);

            return ProductionOrder::query()->with('components')->findOrFail($order->id);
        });
    }
}
