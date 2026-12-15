<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class CashDataPurger implements TenantDataPurger
{
    private const int CHUNK = 1000;

    private const array TABLES = [
        'cash_movements',
        'cash_sessions',
        'cash_registers',
    ];

    public function module(): string
    {
        return 'cash-management';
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
