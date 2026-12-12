<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use Carbon\CarbonImmutable;
use FountainTrade\Manufacturing\Contracts\ProductionOrderData;
use FountainTrade\Manufacturing\Contracts\ProductionOrderDirectory;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Support\ModuleGate;

final readonly class EloquentProductionOrderDirectory implements ProductionOrderDirectory
{
    public function __construct(private ModuleGate $gate) {}

    public function find(int $id): ?ProductionOrderData
    {
        if (! $this->gate->enabled(ProductionOrderWriter::FLAG)) {
            return null;
        }

        return ProductionOrder::query()->with('components')->find($id)?->toData();
    }

    public function open(): array
    {
        if (! $this->gate->enabled(ProductionOrderWriter::FLAG)) {
            return [];
        }

        return $this->map(ProductionOrder::query()
            ->whereIn('status', array_map(static fn (ProductionOrderStatus $status): string => $status->value, ProductionOrderStatus::openStatuses()))
            ->with('components')
            ->orderBy('id')
            ->get());
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! $this->gate->enabled(ProductionOrderWriter::FLAG)) {
            return [];
        }

        return $this->map(ProductionOrder::query()
            ->whereDate('due_on', '>=', $from->toDateString())
            ->whereDate('due_on', '<=', $to->toDateString())
            ->with('components')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get());
    }

    /**
     * @param  iterable<ProductionOrder>  $orders
     * @return list<ProductionOrderData>
     */
    private function map(iterable $orders): array
    {
        $result = [];

        foreach ($orders as $order) {
            $result[] = $order->toData();
        }

        return $result;
    }
}
