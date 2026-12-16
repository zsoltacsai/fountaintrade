<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Jobs;

use App\Database\Backfill\Backfill;
use FountainTrade\Customers\Services\CustomerTaxDuplicates;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class BackfillCustomerTaxNumberClaim extends Backfill
{
    protected function table(): string
    {
        return 'customers_customers';
    }

    protected function pending(Builder $query): void
    {
        $query->where(static function (Builder $pending): void {
            $pending->where(static function (Builder $unclaimed): void {
                $unclaimed->whereNull('tax_number_claim')
                    ->whereNull('anonymized_at')
                    ->whereNotNull('tax_number_key')
                    ->where('tax_number_key', '!=', '');
            })->orWhere(static function (Builder $stale): void {
                $stale->whereNotNull('tax_number_claim')
                    ->where(static function (Builder $differs): void {
                        $differs->whereNull('tax_number_key')->orWhereColumn('tax_number_key', '!=', 'tax_number_claim');
                    });
            });
        });
    }

    protected function copy(Builder $batch): int
    {
        $changed = 0;

        foreach ($batch->orderBy('id')->get(['id', 'tenant_id', 'tax_number_key', 'tax_number_claim', 'anonymized_at']) as $row) {
            $desired = is_string($row->tax_number_key) && $row->tax_number_key !== '' && $row->anonymized_at === null
                ? $row->tax_number_key
                : null;

            if ($this->assign((int) $row->tenant_id, (int) $row->id, $desired)) {
                $changed++;

                continue;
            }

            if ($desired !== null && $row->tax_number_claim !== null && $this->assign((int) $row->tenant_id, (int) $row->id, null)) {
                $changed++;
            }
        }

        return $changed;
    }

    protected function completed(): void
    {
        $groups = (new CustomerTaxDuplicates)->groups($this->tenant === null ? null : (int) $this->tenant);

        if ($groups !== []) {
            Log::warning('customers.tax_number_duplicates', [
                'tenant_id' => $this->tenant,
                'groups' => count($groups),
                'customers' => array_sum(array_column($groups, 'customers')),
            ]);
        }
    }

    private function assign(int $tenantId, int $customerId, ?string $claim): bool
    {
        try {
            return DB::table('customers_customers')
                ->where('tenant_id', $tenantId)
                ->where('id', $customerId)
                ->update(['tax_number_claim' => $claim]) > 0;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
