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
    case ProductionConsumption = 'production_consumption';
    case ProductionOutput = 'production_output';
    case ProductionReversal = 'production_reversal';
    case ChannelSale = 'channel_sale';
    case ChannelReturn = 'channel_return';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => __('inventory::inventory.reasons.receipt'),
            self::Issue => __('inventory::inventory.reasons.issue'),
            self::Adjustment => __('inventory::inventory.reasons.adjustment'),
            self::TransferOut => __('inventory::inventory.reasons.transfer_out'),
            self::TransferIn => __('inventory::inventory.reasons.transfer_in'),
            self::ProductionConsumption => __('inventory::inventory.reasons.production_consumption'),
            self::ProductionOutput => __('inventory::inventory.reasons.production_output'),
            self::ProductionReversal => __('inventory::inventory.reasons.production_reversal'),
            self::ChannelSale => __('inventory::inventory.reasons.channel_sale'),
            self::ChannelReturn => __('inventory::inventory.reasons.channel_return'),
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
