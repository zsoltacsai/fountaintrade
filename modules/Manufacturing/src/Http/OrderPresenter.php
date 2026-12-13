<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Support\Quantity;

final readonly class OrderPresenter
{
    public function __construct(private ProductCatalog $products, private LocationDirectory $locations) {}

    /**
     * @param  iterable<ProductionOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    public function productsFor(iterable $orders): array
    {
        $ids = [];

        foreach ($orders as $order) {
            $ids[] = $order->product_id;

            foreach ($order->components as $component) {
                $ids[] = $component->component_product_id;
            }
        }

        $map = [];

        foreach ($this->products->findMany(array_values(array_unique($ids))) as $id => $product) {
            $map[$id] = ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name, 'unit' => $product->unit, 'archived' => $product->archived];
        }

        return $map;
    }

    /**
     * @return array<int, string>
     */
    public function locationNames(): array
    {
        $names = [];

        foreach ($this->locations->all() as $location) {
            $names[$location->id] = $location->name;
        }

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCompletion(Completion $completion, bool $withCosts = false): array
    {
        return ($withCosts ? ['costs' => [
            'currency' => $completion->currency_code,
            'material' => $completion->material_cost,
            'labor' => $completion->labor_cost,
            'overhead' => $completion->overhead_cost,
            'by_product_credit' => $completion->by_product_credit,
            'unit_cost' => $completion->unit_cost,
            'source' => $completion->cost_source,
            'rule_version' => $completion->cost_rule_version,
            'incomplete' => $completion->cost_incomplete,
        ]] : []) + [
            'id' => $completion->id,
            'sequence' => $completion->sequence,
            'type' => $completion->type,
            'reverses_id' => $completion->reverses_id,
            'reversed' => $completion->type === 'completion' && Completion::query()->where('reverses_id', $completion->id)->exists(),
            'reason' => $completion->reason,
            'good_quantity' => $completion->good_quantity,
            'scrap_quantity' => $completion->scrap_quantity,
            'lot_number' => $completion->lot_number,
            'expires_on' => $completion->expires_on?->toDateString(),
            'occurred_at' => $completion->occurred_at->toIso8601String(),
            'lines' => array_map(static fn ($line): array => [
                'kind' => $line->kind,
                'product_id' => $line->product_id,
                'quantity' => $line->quantity,
                'substitute' => $line->substitute,
                'equivalent_quantity' => $line->equivalent_quantity,
                'stock_movement_id' => $line->stock_movement_id,
                'lots' => array_map(static fn ($lot): array => ['lot_number' => $lot->lot_number, 'expires_on' => $lot->expires_on?->toDateString(), 'quantity' => $lot->quantity], array_values($line->lots->all())),
            ], array_values($completion->lines->all())),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCosts(ProductionOrder $order): array
    {
        $completed = Quantity::toMillis($order->completed_quantity);
        $total = $order->material_cost + $order->labor_cost + $order->overhead_cost - $order->by_product_credit;

        return [
            'currency' => $order->currency_code,
            'material' => $order->material_cost,
            'labor' => $order->labor_cost,
            'overhead' => $order->overhead_cost,
            'by_product_credit' => $order->by_product_credit,
            'total' => $total,
            'unit_cost' => $completed > 0 ? bcdiv(bcmul((string) $total, '1000'), (string) $completed, 4) : null,
            'incomplete' => $order->cost_incomplete,
            'estimate' => true,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @param  array<int, string>  $locations
     * @param  array<int, array<string, string>>|null  $availability
     * @return array<string, mixed>
     */
    public function present(ProductionOrder $order, array $products, array $locations, ?array $availability = null): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'label' => ProductionOrder::label($order->number),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'product' => $products[$order->product_id] ?? ['id' => $order->product_id, 'sku' => null, 'name' => null, 'unit' => null, 'archived' => false],
            'bom_version' => $order->bom_version,
            'location' => ['id' => $order->location_id, 'name' => $locations[$order->location_id] ?? null],
            'planned_quantity' => $order->planned_quantity,
            'completed_quantity' => $order->completed_quantity,
            'scrapped_quantity' => $order->scrapped_quantity,
            'due_on' => $order->due_on?->toDateString(),
            'note' => $order->note,
            'close_reason' => $order->close_reason,
            'released_at' => $order->released_at?->toIso8601String(),
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'components' => $availability === null ? [] : array_map(fn (ProductionOrderComponent $component): array => [
                'line_no' => $component->line_no,
                'product' => $products[$component->component_product_id] ?? ['id' => $component->component_product_id, 'sku' => null, 'name' => null, 'unit' => null, 'archived' => false],
                'loss_percent' => sprintf('%d.%02d', intdiv($component->loss_basis_points, 100), $component->loss_basis_points % 100),
                ...($availability[$component->component_product_id] ?? []),
            ], array_values($order->components->all())),
        ];
    }
}
