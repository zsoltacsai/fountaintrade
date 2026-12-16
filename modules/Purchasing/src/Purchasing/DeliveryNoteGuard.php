<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\Supplier;

final readonly class DeliveryNoteGuard
{
    public function lock(?int $supplierId, ?string $deliveryNoteNumber): void
    {
        if ($supplierId === null || $deliveryNoteNumber === null) {
            return;
        }

        Supplier::query()->whereKey($supplierId)->lockForUpdate()->first(['id']);
    }

    public function overrideReason(?int $supplierId, ?string $deliveryNoteNumber, ?string $requestedOverride): ?string
    {
        if ($supplierId === null || $deliveryNoteNumber === null) {
            return null;
        }

        $existing = Receipt::query()
            ->whereDoesntHave('reversal')
            ->where('supplier_id', $supplierId)
            ->where('delivery_note_number', $deliveryNoteNumber)
            ->orderByDesc('id')
            ->first(['id', 'supplier_name', 'received_at']);

        if ($existing === null) {
            return null;
        }

        $override = $requestedOverride === null ? '' : trim($requestedOverride);

        if ($override === '') {
            throw InvalidPurchase::deliveryNoteConflict($existing->id, $existing->supplier_name, $existing->received_at->toDateString());
        }

        return $override;
    }
}
