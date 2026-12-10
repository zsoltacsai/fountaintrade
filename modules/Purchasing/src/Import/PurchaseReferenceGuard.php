<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Import;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptLine;

final readonly class PurchaseReferenceGuard implements ImportRevertGuard
{
    public function isReferenced(string $target, int $entityId): bool
    {
        return match ($target) {
            'suppliers' => Receipt::query()->where('supplier_id', $entityId)->exists()
                || Order::query()->where('supplier_id', $entityId)->exists(),
            'products' => ReceiptLine::query()->where('product_id', $entityId)->exists()
                || OrderLine::query()->where('product_id', $entityId)->exists(),
            default => false,
        };
    }
}
