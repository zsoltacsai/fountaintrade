<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use Carbon\CarbonImmutable;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptData;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptDirectory;
use FountainTrade\Purchasing\Models\Receipt;

final readonly class EloquentReceiptDirectory implements PurchaseReceiptDirectory
{
    public function find(int|string $id): ?PurchaseReceiptData
    {
        return Receipt::query()->with(['lines', 'reversal'])->find($id)?->toData();
    }

    public function recent(int $limit = 20): array
    {
        return array_values(Receipt::query()
            ->with(['lines', 'reversal'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (Receipt $receipt): PurchaseReceiptData => $receipt->toData())
            ->all());
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Receipt::query()
            ->with(['lines', 'reversal'])
            ->whereDoesntHave('reversal')
            ->whereBetween('received_at', [$from->startOfDay(), $to->endOfDay()])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (Receipt $receipt): PurchaseReceiptData => $receipt->toData())
            ->all());
    }
}
