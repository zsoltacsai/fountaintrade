<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class InventoryDataPurger implements TenantDataPurger
{
    private const int CHUNK = 1000;

    private const array TABLES = [
        'inventory_stock_movement_lots',
        'inventory_stock_movements',
        'inventory_stock_lots',
        'inventory_stock_levels',
        'inventory_stock_thresholds',
        'inventory_stock_transfer_lines',
        'inventory_stock_transfers',
        'inventory_stock_take_lines',
        'inventory_stock_takes',
        'inventory_operations',
        'inventory_locations',
    ];

    public function module(): string
    {
        return 'inventory';
    }

    public function purge(int $tenantId): int
    {
        $removed = 0;

        foreach (self::TABLES as $table) {
            do {
                $deleted = DB::table($table)->where('tenant_id', $tenantId)->limit(self::CHUNK)->delete();
                $removed += $deleted;
            } while ($deleted > 0);
        }

        return $removed;
    }
}
