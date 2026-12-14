<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Shortages;

use Carbon\CarbonImmutable;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLots;
use FountainTrade\Manufacturing\Contracts\BomStatus;
use FountainTrade\Manufacturing\Contracts\MaterialRequirements;
use FountainTrade\Manufacturing\Contracts\MaterialShortageLine;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\Requirement;
use Illuminate\Support\Facades\Gate;

final readonly class EloquentMaterialRequirements implements MaterialRequirements
{
    public const string FLAG = 'manufacturing.purchase-suggestions';

    public const string PERMISSION = 'manufacturing.orders.view';

    private const int MAX_PASSES = 10;

    public function __construct(private StockLedger $ledger, private StockLots $lots, private ModuleGate $gate) {}

    public function shortages(bool $expandToRawMaterials = false): array
    {
        if (! $this->gate->enabled(self::FLAG) || ! $this->gate->enabled('manufacturing.orders')) {
            return [];
        }

        Gate::authorize(self::PERMISSION);

        $today = CarbonImmutable::today();
        $demand = [];
        $meta = [];
        $this->collectDemand($demand, $meta);
        $free = $this->freeStock(array_keys($demand), $today);

        if ($expandToRawMaterials) {
            $this->addOpenOutput($free, $today);
            $this->expand($demand, $meta, $free, $today);
        }

        $lines = [];

        foreach ($demand as $key => $required) {
            [$locationId, $productId] = array_map('intval', explode('|', $key));
            $available = $free[$key] ?? 0;
            $shortage = max(0, $required - $available);

            if ($shortage === 0) {
                continue;
            }

            $orderIds = array_keys($meta[$key]['orders']);
            sort($orderIds);
            $lines[] = new MaterialShortageLine(
                $productId,
                $locationId,
                Quantity::fromMillis($required),
                Quantity::fromMillis($available),
                Quantity::fromMillis($shortage),
                $meta[$key]['due'],
                $orderIds,
            );
        }

        usort($lines, static fn (MaterialShortageLine $left, MaterialShortageLine $right): int => [$left->neededBy ?? '9999-12-31', $left->locationId, $left->productId] <=> [$right->neededBy ?? '9999-12-31', $right->locationId, $right->productId]);

        return $lines;
    }

    /**
     * @param  array<string, int>  $demand
     * @param  array<string, array{due: string|null, orders: array<int, true>}>  $meta
     */
    private function collectDemand(array &$demand, array &$meta): void
    {
        $open = array_map(static fn (ProductionOrderStatus $status): string => $status->value, ProductionOrderStatus::openStatuses());
        $orders = ProductionOrder::query()->whereIn('status', $open)->get(['id', 'location_id', 'due_on'])->keyBy('id');
        $components = ProductionOrderComponent::query()->whereIn('order_id', $orders->keys()->all())->get(['order_id', 'component_product_id', 'required_quantity', 'consumed_quantity']);

        foreach ($components as $component) {
            $remaining = max(0, Quantity::toMillis($component->required_quantity) - Quantity::toMillis($component->consumed_quantity));

            if ($remaining === 0) {
                continue;
            }

            $order = $orders[$component->order_id];
            $key = $order->location_id.'|'.$component->component_product_id;
            $demand[$key] = ($demand[$key] ?? 0) + $remaining;
            $this->remember($meta, $key, $order->due_on?->toDateString(), [$order->id]);
        }
    }

    /**
     * @param  array<string, array{due: string|null, orders: array<int, true>}>  $meta
     * @param  list<int>  $orderIds
     */
    private function remember(array &$meta, string $key, ?string $due, array $orderIds): void
    {
        $meta[$key] ??= ['due' => null, 'orders' => []];

        if ($due !== null && ($meta[$key]['due'] === null || $due < $meta[$key]['due'])) {
            $meta[$key]['due'] = $due;
        }

        foreach ($orderIds as $orderId) {
            $meta[$key]['orders'][$orderId] = true;
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, int>
     */
    private function freeStock(array $keys, CarbonImmutable $today): array
    {
        $free = [];
        $levels = [];

        foreach ($keys as $key) {
            [$locationId, $productId] = array_map('intval', explode('|', $key));

            if (! isset($levels[$locationId])) {
                $levels[$locationId] = [];

                foreach ($this->ledger->levelsAt($locationId) as $level) {
                    $levels[$locationId][$level->productId] = Quantity::toMillis($level->quantity);
                }
            }

            $onHand = $levels[$locationId][$productId] ?? 0;
            $free[$key] = max(0, $onHand - ($onHand > 0 ? $this->expired($locationId, $productId, $today) : 0));
        }

        return $free;
    }

    private function expired(int $locationId, int $productId, CarbonImmutable $today): int
    {
        $total = 0;

        foreach ($this->lots->forProduct($locationId, $productId) as $lot) {
            if ($lot->expiresOn !== null && $lot->expiresOn < $today->toDateString()) {
                $total += Quantity::toMillis($lot->quantity);
            }
        }

        return $total;
    }

    /**
     * @param  array<string, int>  $free
     */
    private function addOpenOutput(array &$free, CarbonImmutable $today): void
    {
        $open = array_map(static fn (ProductionOrderStatus $status): string => $status->value, ProductionOrderStatus::openStatuses());
        $output = [];

        foreach (ProductionOrder::query()->whereIn('status', $open)->get(['product_id', 'location_id', 'planned_quantity', 'completed_quantity']) as $order) {
            $remaining = max(0, Quantity::toMillis($order->planned_quantity) - Quantity::toMillis($order->completed_quantity));

            if ($remaining > 0) {
                $key = $order->location_id.'|'.$order->product_id;
                $output[$key] = ($output[$key] ?? 0) + $remaining;
            }
        }

        $missing = array_values(array_diff(array_keys($output), array_keys($free)));
        $free += $this->freeStock($missing, $today);

        foreach ($output as $key => $quantity) {
            $free[$key] += $quantity;
        }
    }

    /**
     * @param  array<string, int>  $demand
     * @param  array<string, array{due: string|null, orders: array<int, true>}>  $meta
     * @param  array<string, int>  $free
     */
    private function expand(array &$demand, array &$meta, array &$free, CarbonImmutable $today): void
    {
        $boms = [];

        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $changed = false;

            foreach (array_keys($demand) as $key) {
                [$locationId, $productId] = array_map('intval', explode('|', $key));
                $available = $free[$key] ?? 0;
                $shortage = $demand[$key] - $available;

                if ($shortage <= 0) {
                    continue;
                }

                $boms[$productId] ??= $this->activeBom($productId, $today);
                $bom = $boms[$productId];

                if ($bom === null) {
                    continue;
                }

                $demand[$key] = $available;
                $output = Quantity::toMillis($bom->output_quantity);

                foreach ($bom->lines as $line) {
                    $childKey = $locationId.'|'.$line->component_product_id;
                    $demand[$childKey] = ($demand[$childKey] ?? 0) + Requirement::grossMillis(Quantity::toMillis($line->quantity), $shortage, $output, $line->loss_basis_points);
                    $this->remember($meta, $childKey, $meta[$key]['due'], array_keys($meta[$key]['orders']));

                    if (! isset($free[$childKey])) {
                        $free += $this->freeStock([$childKey], $today);
                    }
                }

                $changed = true;
            }

            if (! $changed) {
                return;
            }
        }
    }

    private function activeBom(int $productId, CarbonImmutable $today): ?Bom
    {
        $day = $today->toDateString();

        return Bom::query()
            ->where('product_id', $productId)
            ->where('status', BomStatus::Active->value)
            ->whereDate('valid_from', '<=', $day)
            ->where(static fn ($query) => $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day))
            ->orderByDesc('valid_from')
            ->orderByDesc('version')
            ->with('lines')
            ->first();
    }
}
