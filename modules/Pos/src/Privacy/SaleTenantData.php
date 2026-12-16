<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleReturn;
use Illuminate\Database\Eloquent\Collection;

final readonly class SaleTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    private const array CONFLICT_PERSONAL_KEYS = ['receipt_email', 'note', 'customer_id'];

    private const int CHUNK_SIZE = 200;

    public function priority(): int
    {
        return 50;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        Sale::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(static fn ($query) => $query->whereNotNull('note')->orWhereNotNull('customer_id'))
            ->orderBy('id')
            ->each(function (Sale $sale) use (&$records): void {
                $records[] = [
                    'record' => 'sale',
                    'id' => $sale->id,
                    'receipt_number' => $sale->receipt_number,
                    'customer_id' => $sale->customer_id,
                    'note' => $sale->note,
                ];
            });

        SaleReturn::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('reason')
            ->orderBy('id')
            ->each(function (SaleReturn $return) use (&$records): void {
                $records[] = [
                    'record' => 'return',
                    'id' => $return->id,
                    'receipt_number' => $return->receipt_number,
                    'reason' => $return->reason,
                ];
            });

        OfflineConflict::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->each(function (OfflineConflict $conflict) use (&$records): void {
                $personal = array_intersect_key($conflict->payload, array_flip(self::CONFLICT_PERSONAL_KEYS));

                if ($personal === [] && $conflict->resolution_note === null) {
                    return;
                }

                $records[] = [
                    'record' => 'offline_conflict',
                    'id' => $conflict->id,
                    'payload' => json_encode($personal, JSON_THROW_ON_ERROR),
                    'resolution_note' => $conflict->resolution_note,
                ];
            });

        return new PersonalDataExport('pos', $records);
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $sales = Sale::query()->withoutGlobalScopes()->where('tenant_id', $tenantId);
        $retained = (clone $sales)->count();
        $cleared = (clone $sales)->where(static fn ($query) => $query->whereNotNull('note')->orWhereNotNull('customer_id'))->update(['note' => null, 'customer_id' => null])
            + SaleReturn::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNotNull('reason')->update(['reason' => null])
            + $this->scrubConflicts($tenantId);

        return new ErasureOutcome(
            'pos_sales',
            anonymized: $cleared,
            retained: $retained,
            retentionBasis: $retained > 0 ? SalePersonalDataEraser::RETENTION_BASIS : null,
        );
    }

    private function scrubConflicts(int $tenantId): int
    {
        $scrubbed = 0;

        OfflineConflict::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->chunkById(self::CHUNK_SIZE, function (Collection $conflicts) use (&$scrubbed): void {
                foreach ($conflicts as $conflict) {
                    $payload = array_diff_key($conflict->payload, array_flip(self::CONFLICT_PERSONAL_KEYS));

                    if ($payload === $conflict->payload && $conflict->resolution_note === null) {
                        continue;
                    }

                    $conflict->forceFill(['payload' => $payload, 'resolution_note' => null])->saveQuietly();
                    $scrubbed++;
                }
            });

        return $scrubbed;
    }
}
