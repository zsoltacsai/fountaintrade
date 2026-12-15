<?php

declare(strict_types=1);

namespace App\Dashboard;

enum DashboardWidget: string
{
    case Revenue = 'revenue';
    case LowStock = 'low_stock';
    case RecentSales = 'recent_sales';
    case OpenPurchasing = 'open_purchasing';

    public function permission(): string
    {
        return match ($this) {
            self::Revenue => 'reports.view',
            self::LowStock => 'inventory.stock.view',
            self::RecentSales => 'pos.sales.view',
            self::OpenPurchasing => 'purchasing.view',
        };
    }

    /**
     * @return list<string>
     */
    public function modules(): array
    {
        return match ($this) {
            self::Revenue => ['reports', 'pos'],
            self::LowStock => ['inventory'],
            self::RecentSales => ['pos'],
            self::OpenPurchasing => ['purchasing'],
        };
    }

    public function feature(): ?string
    {
        return match ($this) {
            self::OpenPurchasing => 'purchasing.orders',
            default => null,
        };
    }
}
