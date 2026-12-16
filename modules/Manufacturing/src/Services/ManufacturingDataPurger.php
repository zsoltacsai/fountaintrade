<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class ManufacturingDataPurger implements TenantDataPurger
{
    private const int CHUNK = 1000;

    private const array TABLES = [
        'manufacturing_quality_checks',
        'manufacturing_completion_line_lots',
        'manufacturing_completion_lines',
        'manufacturing_completions',
        'manufacturing_order_reservations',
        'manufacturing_order_components',
        'manufacturing_order_operations',
        'manufacturing_orders',
        'manufacturing_order_sequences',
        'manufacturing_bom_operations',
        'manufacturing_bom_outputs',
        'manufacturing_bom_line_substitutes',
        'manufacturing_bom_lines',
        'manufacturing_boms',
        'manufacturing_settings',
    ];

    public function module(): string
    {
        return 'manufacturing';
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
