<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final readonly class NavVatCategoryMappings
{
    /**
     * @return list<array{vat_rate_code: string, vat_treatment: string, core_rate_valid_from: string, core_rate_valid_to: ?string, nav_category_name: string, nav_valid_from: string, nav_valid_to: ?string, valid_from: string, valid_to: ?string}>
     */
    public function forTenant(int $tenantId): array
    {
        $mappings = DB::table('receipt_data_nav_vat_category_mappings')
            ->where('tenant_id', $tenantId)
            ->orderBy('vat_rate_code')
            ->orderBy('core_rate_valid_from')
            ->orderBy('nav_valid_from')
            ->get([
                'vat_rate_code',
                'vat_treatment',
                'core_rate_valid_from',
                'core_rate_valid_to',
                'nav_category_name',
                'nav_valid_from',
                'nav_valid_to',
                'valid_from',
                'valid_to',
            ])
            ->map(static fn (object $mapping): array => [
                'vat_rate_code' => (string) $mapping->vat_rate_code,
                'vat_treatment' => (string) $mapping->vat_treatment,
                'core_rate_valid_from' => (string) $mapping->core_rate_valid_from,
                'core_rate_valid_to' => $mapping->core_rate_valid_to === null ? null : (string) $mapping->core_rate_valid_to,
                'nav_category_name' => (string) $mapping->nav_category_name,
                'nav_valid_from' => (string) $mapping->nav_valid_from,
                'nav_valid_to' => $mapping->nav_valid_to === null ? null : (string) $mapping->nav_valid_to,
                'valid_from' => (string) $mapping->valid_from,
                'valid_to' => $mapping->valid_to === null ? null : (string) $mapping->valid_to,
            ])
            ->all();

        return array_values($mappings);
    }

    public function save(
        int $tenantId,
        VatRateData $rate,
        string $navCategoryName,
        CarbonImmutable $navValidFrom,
        ?CarbonImmutable $navValidTo,
    ): bool {
        if ($tenantId <= 0 || $rate->treatment === VatTreatment::Unclassified) {
            return false;
        }

        $validFrom = $rate->validFrom->greaterThan($navValidFrom) ? $rate->validFrom : $navValidFrom;
        $validTo = match (true) {
            $rate->validTo === null => $navValidTo,
            $navValidTo === null => $rate->validTo,
            default => $rate->validTo->lessThan($navValidTo) ? $rate->validTo : $navValidTo,
        };

        if ($validTo !== null && $validTo->lessThan($validFrom)) {
            return false;
        }

        $keys = [
            'tenant_id' => $tenantId,
            'vat_rate_code' => $rate->code,
            'core_rate_valid_from' => $rate->validFrom->toDateString(),
            'nav_valid_from' => $navValidFrom->toDateString(),
        ];
        $values = [
            'vat_treatment' => $rate->treatment->value,
            'core_rate_valid_to' => $rate->validTo?->toDateString(),
            'nav_category_name' => $navCategoryName,
            'nav_valid_to' => $navValidTo?->toDateString(),
            'valid_from' => $validFrom->toDateString(),
            'valid_to' => $validTo?->toDateString(),
            'updated_at' => now(),
        ];
        $query = DB::table('receipt_data_nav_vat_category_mappings')->where($keys);

        if ($query->exists()) {
            $query->update($values);
        } else {
            $query->insert($keys + $values + ['created_at' => now()]);
        }

        return true;
    }

    /**
     * @return array{nav_category_name: string, valid_from: string, valid_to: ?string}|null
     */
    public function findForRate(int $tenantId, VatRateData $rate, CarbonImmutable $date): ?array
    {
        $mappings = DB::table('receipt_data_nav_vat_category_mappings')
            ->where('tenant_id', $tenantId)
            ->where('vat_rate_code', $rate->code)
            ->where('vat_treatment', $rate->treatment->value)
            ->where('core_rate_valid_from', $rate->validFrom->toDateString())
            ->whereDate('valid_from', '<=', $date->toDateString())
            ->where(static function (QueryBuilder $query) use ($date): void {
                $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date->toDateString());
            })
            ->get(['nav_category_name', 'valid_from', 'valid_to']);

        if ($mappings->count() !== 1) {
            return null;
        }

        $mapping = $mappings->first();

        if ($mapping === null) {
            return null;
        }

        return [
            'nav_category_name' => (string) $mapping->nav_category_name,
            'valid_from' => (string) $mapping->valid_from,
            'valid_to' => $mapping->valid_to === null ? null : (string) $mapping->valid_to,
        ];
    }
}
