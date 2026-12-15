<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

final readonly class NavVatCategoryMappings
{
    private const int ATTEMPTS = 3;

    private const array CONFLICT_CODES = [1020, 1062, 1205, 1213];

    public function __construct(private AuditLog $audit) {}

    /**
     * @return list<array{id: int, vat_rate_code: string, vat_treatment: string, core_rate_valid_from: string, core_rate_valid_to: ?string, nav_category_name: string, nav_valid_from: string, nav_valid_to: ?string, valid_from: string, valid_to: ?string}>
     */
    public function forTenant(int $tenantId): array
    {
        $mappings = DB::table('receipt_data_nav_vat_category_mappings')
            ->where('tenant_id', $tenantId)
            ->orderBy('vat_rate_code')
            ->orderBy('core_rate_valid_from')
            ->orderBy('nav_valid_from')
            ->get([
                'id',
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
                'id' => (int) $mapping->id,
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

        return $this->withConflictRetry(fn (): bool => DB::transaction(function () use ($tenantId, $rate, $keys, $values, $validFrom, $validTo): bool {
            $this->lockTenant($tenantId);

            $existing = DB::table('receipt_data_nav_vat_category_mappings')
                ->where('tenant_id', $tenantId)
                ->where('vat_rate_code', $rate->code)
                ->where('core_rate_valid_from', $rate->validFrom->toDateString())
                ->lockForUpdate()
                ->get();

            $replaced = $existing
                ->filter(static fn (stdClass $row): bool => (string) $row->nav_valid_from !== $keys['nav_valid_from']
                    && substr((string) $row->valid_from, 0, 10) <= ($validTo?->toDateString() ?? '9999-12-31')
                    && ($row->valid_to === null || substr((string) $row->valid_to, 0, 10) >= $validFrom->toDateString()));
            $previous = $existing->first(static fn (stdClass $row): bool => (string) $row->nav_valid_from === $keys['nav_valid_from']);

            if ($replaced->isNotEmpty()) {
                DB::table('receipt_data_nav_vat_category_mappings')->whereIn('id', $replaced->pluck('id')->all())->delete();
            }

            if ($previous !== null) {
                DB::table('receipt_data_nav_vat_category_mappings')->where('id', $previous->id)->update($values);
            } else {
                DB::table('receipt_data_nav_vat_category_mappings')->insert($keys + $values + ['created_at' => now()]);
            }

            $this->audit->record(new AuditEntry(
                action: 'receipt_data.vat_mapping.saved',
                tenantId: $tenantId,
                subjectType: 'receipt_data_nav_vat_category_mapping',
                subjectId: $rate->code,
                context: [
                    'vat_rate_code' => $rate->code,
                    'nav_category_name' => $values['nav_category_name'],
                    'nav_valid_from' => $keys['nav_valid_from'],
                    'previous' => $previous === null ? null : $this->summary($previous),
                    'replaced' => $replaced->map(fn (stdClass $row): array => $this->summary($row))->values()->all(),
                ],
                occurredAt: CarbonImmutable::now(),
            ));

            return true;
        }));
    }

    public function delete(int $tenantId, int $id): bool
    {
        return $this->withConflictRetry(fn (): bool => DB::transaction(function () use ($tenantId, $id): bool {
            $this->lockTenant($tenantId);

            $row = DB::table('receipt_data_nav_vat_category_mappings')
                ->where('tenant_id', $tenantId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return false;
            }

            DB::table('receipt_data_nav_vat_category_mappings')->where('id', $id)->delete();

            $this->audit->record(new AuditEntry(
                action: 'receipt_data.vat_mapping.deleted',
                tenantId: $tenantId,
                subjectType: 'receipt_data_nav_vat_category_mapping',
                subjectId: (string) $row->vat_rate_code,
                context: ['deleted' => $this->summary($row)],
                occurredAt: CarbonImmutable::now(),
            ));

            return true;
        }));
    }

    private function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
    }

    /**
     * @param  Closure(): bool  $write
     */
    private function withConflictRetry(Closure $write): bool
    {
        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            try {
                return $write();
            } catch (QueryException|DeadlockException $exception) {
                if (! in_array($this->conflictCode($exception), self::CONFLICT_CODES, true)) {
                    throw $exception;
                }
            }
        }

        return false;
    }

    private function conflictCode(Throwable $exception): int
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof QueryException) {
                return (int) ($current->errorInfo[1] ?? 0);
            }
        }

        return 0;
    }

    public function categoryMatchesRate(string $navCategoryName, VatRateData $rate): bool
    {
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*%$/', trim($navCategoryName), $matches) !== 1) {
            return true;
        }

        return (int) round(((float) str_replace(',', '.', $matches[1])) * 100) === $rate->rateBasisPoints;
    }

    /**
     * @return array{vat_rate_code: string, nav_category_name: string, nav_valid_from: string, nav_valid_to: ?string, valid_from: string, valid_to: ?string}
     */
    private function summary(stdClass $row): array
    {
        return [
            'vat_rate_code' => (string) $row->vat_rate_code,
            'nav_category_name' => (string) $row->nav_category_name,
            'nav_valid_from' => substr((string) $row->nav_valid_from, 0, 10),
            'nav_valid_to' => $row->nav_valid_to === null ? null : substr((string) $row->nav_valid_to, 0, 10),
            'valid_from' => substr((string) $row->valid_from, 0, 10),
            'valid_to' => $row->valid_to === null ? null : substr((string) $row->valid_to, 0, 10),
        ];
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
