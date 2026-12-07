<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

enum StockMovementReason: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Adjustment = 'adjustment';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => __('inventory::inventory.reasons.receipt'),
            self::Issue => __('inventory::inventory.reasons.issue'),
            self::Adjustment => __('inventory::inventory.reasons.adjustment'),
            self::TransferOut => __('inventory::inventory.reasons.transfer_out'),
            self::TransferIn => __('inventory::inventory.reasons.transfer_in'),
        };
    }

    /**
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Receipt, self::Issue, self::Adjustment];
    }
}
