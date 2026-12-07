<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

enum StockTakeStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('inventory::inventory.stock_takes.status.open'),
            self::Completed => __('inventory::inventory.stock_takes.status.completed'),
            self::Cancelled => __('inventory::inventory.stock_takes.status.cancelled'),
        };
    }
}
