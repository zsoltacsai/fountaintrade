<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Reports;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Contracts\CompletionReportRow;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ManufacturingReportSource;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Costing\CostCalculator;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\CompletionLine;
use FountainTrade\Manufacturing\Models\CompletionLineLot;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\TenantClock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final readonly class ManufacturingReports implements ManufacturingReportSource
{
    public const string PERMISSION = 'manufacturing.orders.view';

    public const string COST_PERMISSION = 'manufacturing.costs.view';

    public const int MAX_ROWS = 10000;

    public const int MAX_DAYS = 366;

    public const int MAX_TRACE_DEPTH = 10;

    private const int CHUNK = 500;

    public function __construct(
        private ModuleGate $gate,
        private ProductCatalog $products,
        private LocationDirectory $locations,
        private TenantClock $clock,
    ) {}

    public function completions(CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! $this->gate->enabled('manufacturing.orders')) {
            return [];
        }

        Gate::authorize(self::PERMISSION);

        $showCosts = $this->mayViewCosts();
        $completions = $this->completionsBetween($from, $to);
        $orders = $this->orders($completions->pluck('order_id')->all());

        return array_values($completions->map(static function (Completion $completion) use ($orders, $showCosts): CompletionReportRow {
            $order = $orders[$completion->order_id];

            return new CompletionReportRow(
                $completion->id,
                $order->id,
                $order->number,
                $completion->type,
                $order->product_id,
                $order->location_id,
                $completion->good_quantity,
                $completion->scrap_quantity,
                $completion->lot_number,
                $completion->occurred_at->toImmutable(),
                $showCosts ? $completion->currency_code : null,
                $showCosts ? $completion->material_cost + $completion->labor_cost + $completion->overhead_cost - $completion->by_product_credit : null,
                $showCosts ? $completion->unit_cost : null,
                $showCosts ? $completion->cost_incomplete : null,
            );
        })->all());
    }

    public function log(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $showCosts = $this->mayViewCosts();
        $rows = $this->completions($from, $to);
        $names = $this->names(array_map(static fn (CompletionReportRow $row): int => $row->productId, $rows));
        $locations = $this->locationNames();
        $columns = ['completion_id', 'order', 'type', 'product_sku', 'product_name', 'location', 'good_quantity', 'scrap_quantity', 'lot_number', 'occurred_at', 'actor_id'];

        if ($showCosts) {
            array_push($columns, 'currency', 'total_cost', 'unit_cost', 'cost_incomplete');
        }

        $actors = Completion::query()->whereIn('id', array_map(static fn (CompletionReportRow $row): int => $row->completionId, $rows))->pluck('actor_id', 'id');
        $table = [];

        foreach ($rows as $row) {
            $entry = [
                'completion_id' => $row->completionId,
                'order' => ProductionOrder::label($row->orderNumber),
                'type' => $row->type,
                'product_sku' => $names[$row->productId]['sku'] ?? null,
                'product_name' => $names[$row->productId]['name'] ?? null,
                'location' => $locations[$row->locationId] ?? null,
                'good_quantity' => $row->goodQuantity,
                'scrap_quantity' => $row->scrapQuantity,
                'lot_number' => $row->lotNumber,
                'occurred_at' => $row->occurredAt->toIso8601String(),
                'actor_id' => $actors[$row->completionId] ?? null,
            ];

            if ($showCosts) {
                $entry += ['currency' => $row->currencyCode, 'total_cost' => $row->totalCost, 'unit_cost' => $row->unitCost, 'cost_incomplete' => $row->costIncomplete];
            }

            $table[] = $entry;
        }

        return new ReportTable($columns, $table);
    }

    public function yield(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $this->authorize();
        $completions = $this->completionsBetween($from, $to);
        $orders = $this->orders($completions->pluck('order_id')->all());
        /** @var array<int, array{orders: array<int, true>, planned: int, good: int, scrap: int}> $groups */
        $groups = [];

        foreach ($completions as $completion) {
            $order = $orders[$completion->order_id];
            $sign = $completion->type === 'reversal' ? -1 : 1;
            $group = $groups[$order->product_id] ?? ['orders' => [], 'planned' => 0, 'good' => 0, 'scrap' => 0];

            if (! isset($group['orders'][$order->id])) {
                $group['orders'][$order->id] = true;
                $group['planned'] += Quantity::toMillis($order->planned_quantity);
            }

            $group['good'] += $sign * Quantity::toMillis($completion->good_quantity);
            $group['scrap'] += $sign * Quantity::toMillis($completion->scrap_quantity);
            $groups[$order->product_id] = $group;
        }

        $names = $this->names(array_keys($groups));
        $rows = [];

        foreach ($groups as $productId => $group) {
            $processed = $group['good'] + $group['scrap'];
            $rows[] = [
                'product_sku' => $names[$productId]['sku'] ?? null,
                'product_name' => $names[$productId]['name'] ?? null,
                'orders' => count($group['orders']),
                'planned_quantity' => Quantity::fromMillis($group['planned']),
                'good_quantity' => Quantity::fromMillis(max(0, $group['good'])),
                'scrap_quantity' => Quantity::fromMillis(max(0, $group['scrap'])),
                'scrap_rate_percent' => $processed > 0 ? bcadd(bcdiv((string) ($group['scrap'] * 100), (string) $processed, 6), '0.005', 2) : '0.00',
                'over_planned_quantity' => Quantity::fromMillis(max(0, $processed - $group['planned'])),
            ];
        }

        usort($rows, static fn (array $left, array $right): int => [$left['product_sku'], $left['product_name']] <=> [$right['product_sku'], $right['product_name']]);

        return new ReportTable(['product_sku', 'product_name', 'orders', 'planned_quantity', 'good_quantity', 'scrap_quantity', 'scrap_rate_percent', 'over_planned_quantity'], $rows);
    }

    public function consumption(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $this->authorize();
        $ids = $this->completionsBetween($from, $to)->pluck('id')->all();
        /** @var array<int, array{consumed: int, as_substitute: int}> $totals */
        $totals = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (CompletionLine::query()->whereIn('completion_id', $chunk)->where('kind', 'consumption')->get(['product_id', 'quantity', 'substitute']) as $line) {
                $millis = -$this->signedMillis($line->quantity);
                $total = $totals[$line->product_id] ?? ['consumed' => 0, 'as_substitute' => 0];
                $total['consumed'] += $millis;
                $total['as_substitute'] += $line->substitute ? $millis : 0;
                $totals[$line->product_id] = $total;
            }
        }

        $names = $this->names(array_keys($totals));
        $rows = [];

        foreach ($totals as $productId => $total) {
            $rows[] = [
                'product_sku' => $names[$productId]['sku'] ?? null,
                'product_name' => $names[$productId]['name'] ?? null,
                'consumed_quantity' => Quantity::fromMillis(max(0, $total['consumed'])),
                'as_substitute_quantity' => Quantity::fromMillis(max(0, $total['as_substitute'])),
            ];
        }

        usort($rows, static fn (array $left, array $right): int => [$left['product_sku'], $left['product_name']] <=> [$right['product_sku'], $right['product_name']]);

        return new ReportTable(['product_sku', 'product_name', 'consumed_quantity', 'as_substitute_quantity'], $rows);
    }

    public function openOrders(): ReportTable
    {
        $this->authorize();
        $open = array_map(static fn (ProductionOrderStatus $status): string => $status->value, ProductionOrderStatus::openStatuses());
        $orders = ProductionOrder::query()->whereIn('status', $open)->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->limit(self::MAX_ROWS + 1)->get();

        if ($orders->count() > self::MAX_ROWS) {
            throw InvalidProduction::reportTooLarge();
        }

        $names = $this->names($orders->pluck('product_id')->all());
        $locations = $this->locationNames();
        $today = $this->clock->today();
        $rows = [];

        foreach ($orders as $order) {
            $remaining = max(0, Quantity::toMillis($order->planned_quantity) - Quantity::toMillis($order->completed_quantity) - Quantity::toMillis($order->scrapped_quantity));
            $overdue = $order->due_on !== null && $order->due_on->toImmutable()->startOfDay()->lt($today) ? (int) $order->due_on->toImmutable()->startOfDay()->diffInDays($today) : 0;
            $rows[] = [
                'order' => ProductionOrder::label($order->number),
                'status' => $order->status->value,
                'product_sku' => $names[$order->product_id]['sku'] ?? null,
                'product_name' => $names[$order->product_id]['name'] ?? null,
                'location' => $locations[$order->location_id] ?? null,
                'planned_quantity' => $order->planned_quantity,
                'completed_quantity' => $order->completed_quantity,
                'scrapped_quantity' => $order->scrapped_quantity,
                'remaining_quantity' => Quantity::fromMillis($remaining),
                'due_on' => $order->due_on?->toDateString(),
                'days_overdue' => $overdue,
            ];
        }

        return new ReportTable(['order', 'status', 'product_sku', 'product_name', 'location', 'planned_quantity', 'completed_quantity', 'scrapped_quantity', 'remaining_quantity', 'due_on', 'days_overdue'], $rows);
    }

    public function cost(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $this->authorize();
        $this->gate->assert(CostCalculator::FLAG);
        Gate::authorize(self::COST_PERMISSION);

        $orderIds = $this->completionsBetween($from, $to)->where('type', 'completion')->pluck('order_id')->unique()->values()->all();
        $orders = $this->orders($orderIds);
        $names = $this->names($orders->pluck('product_id')->all());
        $rows = [];

        foreach ($orders->sortBy('number') as $order) {
            $total = $order->material_cost + $order->labor_cost + $order->overhead_cost - $order->by_product_credit;
            $good = Quantity::toMillis($order->completed_quantity);
            $rows[] = [
                'order' => ProductionOrder::label($order->number),
                'product_sku' => $names[$order->product_id]['sku'] ?? null,
                'product_name' => $names[$order->product_id]['name'] ?? null,
                'currency' => $order->currency_code,
                'material_cost' => $order->material_cost,
                'labor_cost' => $order->labor_cost,
                'overhead_cost' => $order->overhead_cost,
                'by_product_credit' => $order->by_product_credit,
                'total_cost' => $total,
                'good_quantity' => $order->completed_quantity,
                'unit_cost' => $good > 0 ? bcdiv((string) ($total * 1000), (string) $good, 4) : null,
                'cost_basis' => 'estimated',
                'cost_incomplete' => $order->cost_incomplete,
            ];
        }

        return new ReportTable(['order', 'product_sku', 'product_name', 'currency', 'material_cost', 'labor_cost', 'overhead_cost', 'by_product_credit', 'total_cost', 'good_quantity', 'unit_cost', 'cost_basis', 'cost_incomplete'], $rows);
    }

    public function trace(string $lot, string $direction): ReportTable
    {
        $this->authorize();
        $lot = trim($lot);

        if ($lot === '' || mb_strlen($lot) > 64) {
            throw InvalidProduction::invalidLot();
        }

        $forward = $direction !== 'backward';
        $rows = [];
        $visited = [];
        $frontier = [['product' => null, 'lot' => $lot]];
        $truncated = false;

        for ($depth = 1; $depth <= self::MAX_TRACE_DEPTH && $frontier !== []; $depth++) {
            [$stepRows, $next, $seen] = $this->traceStep($frontier, $forward, $depth, self::MAX_ROWS - count($rows));
            array_push($rows, ...$stepRows);
            $visited += $seen;
            $frontier = [];

            foreach ($next as $key => $entry) {
                if (! isset($visited[$key])) {
                    $visited[$key] = true;
                    $frontier[] = $entry;
                }
            }

            $truncated = $depth === self::MAX_TRACE_DEPTH && $frontier !== [];
        }

        return new ReportTable(['depth', 'lot_number', 'product_sku', 'quantity', 'completion_id', 'order', 'occurred_at', 'related_kind', 'related_product_sku', 'related_lot_number', 'related_expires_on', 'related_quantity'], $rows, $truncated);
    }

    /**
     * @param  list<array{product: int|null, lot: string}>  $frontier
     * @return array{0: list<array<string, int|string|bool|null>>, 1: array<string, array{product: int|null, lot: string}>, 2: array<string, true>}
     */
    private function traceStep(array $frontier, bool $forward, int $depth, int $room): array
    {
        $seedKinds = $forward ? ['consumption'] : ['output', 'by_product'];
        $otherKinds = $forward ? ['output', 'by_product'] : ['consumption'];
        $lotNames = array_values(array_unique(array_map(static fn (array $entry): string => $entry['lot'], $frontier)));
        $wanted = [];

        foreach ($frontier as $entry) {
            $wanted[$entry['lot']][] = $entry['product'];
        }

        $seedLots = collect();

        foreach (array_chunk($lotNames, self::CHUNK) as $chunk) {
            $seedLots = $seedLots->concat(CompletionLineLot::query()->whereIn('lot_number', $chunk)->limit(self::MAX_ROWS + 1)->get());

            if ($seedLots->count() > self::MAX_ROWS) {
                throw InvalidProduction::reportTooLarge();
            }
        }

        $seedLines = collect();

        foreach (array_chunk($seedLots->pluck('completion_line_id')->unique()->all(), self::CHUNK) as $chunk) {
            $seedLines = $seedLines->concat(CompletionLine::query()->whereIn('id', $chunk)->whereIn('kind', $seedKinds)->get());
        }

        $seedLines = $seedLines->keyBy('id');
        $completionIds = $seedLines->pluck('completion_id')->unique()->values()->all();
        $reversed = [];
        $completions = collect();

        foreach (array_chunk($completionIds, self::CHUNK) as $chunk) {
            $reversed = array_merge($reversed, Completion::query()->whereIn('reverses_id', $chunk)->pluck('reverses_id')->all());
            $completions = $completions->concat(Completion::query()->whereIn('id', $chunk)->where('type', 'completion')->get());
        }

        $completions = $completions->reject(static fn (Completion $completion): bool => in_array($completion->id, $reversed, true))->keyBy('id');
        $orders = $this->orders($completions->pluck('order_id')->all());
        $matched = [];

        foreach ($seedLots as $seedLot) {
            $seed = $seedLines[$seedLot->completion_line_id] ?? null;
            $completion = $seed === null ? null : ($completions[$seed->completion_id] ?? null);

            if ($completion !== null && (in_array($seed->product_id, $wanted[$seedLot->lot_number] ?? [], true) || in_array(null, $wanted[$seedLot->lot_number] ?? [], true))) {
                $matched[$completion->id] = true;
            }
        }

        $matchedIds = array_keys($matched);
        $lineCount = 0;

        foreach (array_chunk($matchedIds, self::CHUNK) as $chunk) {
            $lineCount += CompletionLine::query()->whereIn('completion_id', $chunk)->whereIn('kind', $otherKinds)->count();

            if ($lineCount > $room) {
                throw InvalidProduction::reportTooLarge();
            }
        }

        $otherLines = collect();

        foreach (array_chunk($matchedIds, self::CHUNK) as $chunk) {
            $otherLines = $otherLines->concat(CompletionLine::query()->whereIn('completion_id', $chunk)->whereIn('kind', $otherKinds)->with('lots')->orderBy('id')->get());
        }

        $otherLines = $otherLines->groupBy('completion_id');
        $names = $this->names(array_merge($seedLines->pluck('product_id')->all(), $otherLines->flatten(1)->pluck('product_id')->all()));
        $rows = [];
        $next = [];
        $seen = [];

        foreach ($seedLots as $seedLot) {
            $seed = $seedLines[$seedLot->completion_line_id] ?? null;
            $completion = $seed === null ? null : ($completions[$seed->completion_id] ?? null);

            if ($seed === null || $completion === null || ! in_array($seed->product_id, $wanted[$seedLot->lot_number] ?? [], true) && ! in_array(null, $wanted[$seedLot->lot_number] ?? [], true)) {
                continue;
            }

            $seen[$seed->product_id.'|'.$seedLot->lot_number] = true;

            foreach ($otherLines[$completion->id] ?? [] as $other) {
                $lots = $other->lots->isEmpty() ? [null] : $other->lots->all();

                foreach ($lots as $otherLot) {
                    if (count($rows) >= $room) {
                        throw InvalidProduction::reportTooLarge();
                    }

                    $rows[] = [
                        'depth' => $depth,
                        'lot_number' => $seedLot->lot_number,
                        'product_sku' => $names[$seed->product_id]['sku'] ?? null,
                        'quantity' => Quantity::fromMillis(abs($this->signedMillis($seedLot->quantity))),
                        'completion_id' => $completion->id,
                        'order' => ProductionOrder::label($orders[$completion->order_id]->number),
                        'occurred_at' => $completion->occurred_at->toIso8601String(),
                        'related_kind' => $other->kind,
                        'related_product_sku' => $names[$other->product_id]['sku'] ?? null,
                        'related_lot_number' => $otherLot?->lot_number,
                        'related_expires_on' => $otherLot?->expires_on?->toDateString(),
                        'related_quantity' => Quantity::fromMillis(abs($this->signedMillis($otherLot === null ? $other->quantity : $otherLot->quantity))),
                    ];

                    if ($otherLot !== null) {
                        $next[$other->product_id.'|'.$otherLot->lot_number] = ['product' => $other->product_id, 'lot' => $otherLot->lot_number];
                    }
                }
            }
        }

        return [$rows, $next, $seen];
    }

    private function authorize(): void
    {
        $this->gate->assert('manufacturing.orders');
        Gate::authorize(self::PERMISSION);
    }

    private function mayViewCosts(): bool
    {
        return $this->gate->enabled(CostCalculator::FLAG) && Gate::allows(self::COST_PERMISSION);
    }

    /**
     * @return Collection<int, Completion>
     */
    private function completionsBetween(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $this->authorize();

        if ($from->gt($to) || $from->diffInDays($to) > self::MAX_DAYS) {
            throw InvalidProduction::invalidPeriod();
        }

        $completions = Completion::query()
            ->where('occurred_at', '>=', $this->clock->startOfDay($from))
            ->where('occurred_at', '<', $this->clock->startOfNextDay($to))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->limit(self::MAX_ROWS + 1)
            ->get();

        if ($completions->count() > self::MAX_ROWS) {
            throw InvalidProduction::reportTooLarge();
        }

        return $completions;
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, ProductionOrder>
     */
    private function orders(array $ids): Collection
    {
        $orders = collect();

        foreach (array_chunk(array_values(array_unique($ids)), self::CHUNK) as $chunk) {
            $orders = $orders->concat(ProductionOrder::query()->whereIn('id', $chunk)->get());
        }

        return $orders->keyBy('id');
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, array{sku: string|null, name: string|null}>
     */
    private function names(array $productIds): array
    {
        $names = [];

        foreach (array_chunk(array_values(array_unique($productIds)), self::CHUNK) as $chunk) {
            foreach ($this->products->findMany($chunk) as $id => $product) {
                $names[$id] = ['sku' => $product->sku, 'name' => $product->name];
            }
        }

        return $names;
    }

    /**
     * @return array<int, string>
     */
    private function locationNames(): array
    {
        $names = [];

        foreach ($this->locations->all() as $location) {
            $names[$location->id] = $location->name;
        }

        return $names;
    }

    private function signedMillis(string $value): int
    {
        return str_starts_with($value, '-') ? -Quantity::toMillis(substr($value, 1)) : Quantity::toMillis($value);
    }
}
