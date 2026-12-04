<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Models\Sale;

final readonly class EloquentSaleDirectory implements SaleDirectory
{
    public function find(int|string $id): ?SaleData
    {
        return Sale::query()->with('lines')->find($id)?->toData();
    }

    public function recent(int $limit = 20): array
    {
        return array_values(Sale::query()
            ->with('lines')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (Sale $sale): SaleData => $sale->toData())
            ->all());
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Sale::query()
            ->with('lines')
            ->whereBetween('completed_at', [$this->storedBound($from->startOfDay()), $this->storedBound($to->endOfDay())])
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (Sale $sale): SaleData => $sale->toData())
            ->all());
    }

    private function storedBound(CarbonImmutable $bound): CarbonImmutable
    {
        return $bound->setTimezone((string) config('app.timezone'));
    }
}
