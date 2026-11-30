<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

enum StockMovementReason: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => __('inventory::inventory.reasons.receipt'),
            self::Issue => __('inventory::inventory.reasons.issue'),
            self::Adjustment => __('inventory::inventory.reasons.adjustment'),
        };
    }
}
