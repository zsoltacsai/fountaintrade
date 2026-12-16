<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\ReceiptData\Privacy\ReceiptDataTenantData;
use Illuminate\Support\Facades\DB;

final readonly class ReceiptDataDataPurger implements TenantDataPurger
{
    private const int CHUNK = 500;

    public function module(): string
    {
        return 'receipt-data';
    }

    public function purge(int $tenantId): int
    {
        $removed = 0;

        foreach ([...ReceiptDataTenantData::ERASED_TABLES, ...ReceiptDataTenantData::RETAINED_TABLES] as $table) {
            do {
                $deleted = DB::table($table)->where('tenant_id', $tenantId)->limit(self::CHUNK)->delete();
                $removed += $deleted;
            } while ($deleted > 0);
        }

        return $removed;
    }
}
