<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use Illuminate\Support\Facades\DB;

final readonly class AssemblyService
{
    public function __construct(private ProductionOrderWriter $orders, private CompletionWriter $completions) {}

    public function assemble(OrderInput $input, string $operationKey, ?string $lotNumber, ?string $expiresOn, ?int $actorId): ProductionOrder
    {
        $existing = Completion::query()->where('operation_key', trim($operationKey))->first();

        if ($existing !== null) {
            return ProductionOrder::query()->with('components')->findOrFail($existing->order_id);
        }

        return DB::transaction(function () use ($input, $operationKey, $lotNumber, $expiresOn, $actorId): ProductionOrder {
            $order = $this->orders->create($input, $actorId);
            $order = $this->orders->release($order, $actorId);
            $this->completions->complete($order, new CompletionInput($operationKey, $input->plannedQuantity, '0', $lotNumber, $expiresOn), $actorId);

            return ProductionOrder::query()->with('components')->findOrFail($order->id);
        });
    }
}
