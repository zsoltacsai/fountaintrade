<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use FountainTrade\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;

final class CustomerTaxKeyRepair
{
    private const int CHUNK = 500;

    /** @var array<int, true> */
    private array $checked = [];

    public function ensure(int $tenantId): void
    {
        $marker = $tenantId;

        if (isset($this->checked[$marker])) {
            return;
        }

        while (true) {
            $rows = Customer::query()
                ->whereNull('tax_number_key')
                ->whereNotNull('tax_number')
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get(['id', 'tax_number']);

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                DB::table('customers_customers')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $row->id)
                    ->update(['tax_number_key' => CustomerInputNormalizer::taxNumberKey($row->tax_number) ?? '']);
            }
        }

        $this->checked[$marker] = true;
    }
}
