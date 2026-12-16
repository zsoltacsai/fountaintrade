<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use Illuminate\Support\Facades\DB;

final class CustomerTaxDuplicates
{
    private const int IDS_PER_GROUP = 50;

    /**
     * @return list<array{tenant_id: int, customers: int, ids: list<int>}>
     */
    public function groups(?int $tenantId = null): array
    {
        $query = DB::table('customers_customers')
            ->select('tenant_id', 'tax_number_key')
            ->selectRaw('count(*) as customers')
            ->whereNotNull('tax_number_key')
            ->where('tax_number_key', '!=', '')
            ->groupBy('tenant_id', 'tax_number_key')
            ->havingRaw('count(*) > 1')
            ->orderBy('tenant_id')
            ->orderBy('tax_number_key');

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $groups = [];

        foreach ($query->get() as $group) {
            $groups[] = [
                'tenant_id' => (int) $group->tenant_id,
                'customers' => (int) $group->customers,
                'ids' => array_values(array_map(
                    static fn (mixed $id): int => (int) $id,
                    DB::table('customers_customers')
                        ->where('tenant_id', $group->tenant_id)
                        ->where('tax_number_key', $group->tax_number_key)
                        ->orderBy('id')
                        ->limit(self::IDS_PER_GROUP)
                        ->pluck('id')
                        ->all(),
                )),
            ];
        }

        return $groups;
    }
}
