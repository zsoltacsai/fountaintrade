<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Jobs;

use App\Database\Backfill\Backfill;
use FountainTrade\Purchasing\Services\SupplierInputNormalizer;
use Illuminate\Database\Query\Builder;

final class BackfillSupplierTaxNumberKey extends Backfill
{
    protected function table(): string
    {
        return 'purchasing_suppliers';
    }

    protected function pending(Builder $query): void
    {
        $query->whereNull('tax_number_key')->whereNotNull('tax_number');
    }

    protected function copy(Builder $batch): int
    {
        $copied = 0;

        foreach ($batch->get(['id', 'tenant_id', 'tax_number']) as $row) {
            $key = SupplierInputNormalizer::taxNumberKey(is_string($row->tax_number) ? $row->tax_number : null);

            $copied += $batch->newQuery()
                ->from('purchasing_suppliers')
                ->where('tenant_id', $row->tenant_id)
                ->where('id', $row->id)
                ->update(['tax_number_key' => $key ?? '']);
        }

        return $copied;
    }
}
