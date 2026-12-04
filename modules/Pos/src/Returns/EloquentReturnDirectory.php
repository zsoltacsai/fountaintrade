<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Returns;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleReturnData;
use FountainTrade\Pos\Models\SaleReturn;

final readonly class EloquentReturnDirectory implements ReturnDirectory
{
    public function find(int|string $id): ?SaleReturnData
    {
        return SaleReturn::query()->with('lines')->find($id)?->toData();
    }

    public function forSale(int|string $saleId): array
    {
        return array_values(SaleReturn::query()
            ->with('lines')
            ->where('sale_id', $saleId)
            ->orderByDesc('returned_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (SaleReturn $return): SaleReturnData => $return->toData())
            ->all());
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(SaleReturn::query()
            ->with('lines')
            ->whereBetween('returned_at', [$this->storedBound($from->startOfDay()), $this->storedBound($to->endOfDay())])
            ->orderBy('returned_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (SaleReturn $return): SaleReturnData => $return->toData())
            ->all());
    }

    private function storedBound(CarbonImmutable $bound): CarbonImmutable
    {
        return $bound->setTimezone((string) config('app.timezone'));
    }
}
