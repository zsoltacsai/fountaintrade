<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Jobs;

use App\Database\Backfill\Backfill;
use FountainTrade\Customers\Services\CustomerInputNormalizer;
use Illuminate\Database\Query\Builder;

final class BackfillCustomerTaxNumberKey extends Backfill
{
    protected function table(): string
    {
        return 'customers_customers';
    }

    protected function pending(Builder $query): void
    {
        $query->whereNull('tax_number_key')->whereNotNull('tax_number');
    }

    protected function completed(): void
    {
        BackfillCustomerTaxNumberClaim::dispatch($this->tenant);
    }

    protected function copy(Builder $batch): int
    {
        $copied = 0;

        foreach ($batch->get(['id', 'tenant_id', 'tax_number']) as $row) {
            $key = CustomerInputNormalizer::taxNumberKey(is_string($row->tax_number) ? $row->tax_number : null);

            $copied += $batch->newQuery()
                ->from('customers_customers')
                ->where('tenant_id', $row->tenant_id)
                ->where('id', $row->id)
                ->update(['tax_number_key' => $key ?? '']);
        }

        return $copied;
    }
}
