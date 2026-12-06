<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Services;

use FountainTrade\Purchasing\Models\Supplier;
use Illuminate\Support\Facades\DB;

final class SupplierTaxKeyRepair
{
    private const int CHUNK = 500;

    /** @var array<int, true> */
    private array $checked = [];

    public function ensure(int $tenantId): void
    {
        if (isset($this->checked[$tenantId])) {
            return;
        }

        while (true) {
            $rows = Supplier::query()
                ->whereNull('tax_number_key')
                ->whereNotNull('tax_number')
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get(['id', 'tax_number']);

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                DB::table('purchasing_suppliers')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $row->id)
                    ->update(['tax_number_key' => SupplierInputNormalizer::taxNumberKey($row->tax_number) ?? '']);
            }
        }

        $this->checked[$tenantId] = true;
    }
}
