<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Purchasing\Contracts\PurchaseReceiptData;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptDirectory;
use FountainTrade\Purchasing\Models\Receipt;

final readonly class EloquentReceiptDirectory implements PurchaseReceiptDirectory
{
    public function find(int|string $id): ?PurchaseReceiptData
    {
        return Receipt::query()->with('lines')->find($id)?->toData();
    }

    public function recent(int $limit = 20): array
    {
        return array_values(Receipt::query()
            ->with('lines')
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (Receipt $receipt): PurchaseReceiptData => $receipt->toData())
            ->all());
    }
}
