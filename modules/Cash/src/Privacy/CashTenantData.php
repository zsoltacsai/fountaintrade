<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Privacy;

use FountainTrade\Cash\Models\CashMovement;
use FountainTrade\Cash\Models\CashSession;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;

final readonly class CashTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    public function priority(): int
    {
        return 120;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        CashSession::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(static fn ($query) => $query->whereNotNull('opened_by')->orWhereNotNull('closed_by')->orWhereNotNull('closing_note'))
            ->orderBy('id')
            ->each(function (CashSession $session) use (&$records): void {
                $records[] = [
                    'record' => 'session',
                    'id' => $session->id,
                    'register_id' => $session->register_id,
                    'opened_by' => $session->opened_by,
                    'closed_by' => $session->closed_by,
                    'closing_note' => $session->closing_note,
                    'opened_at' => $session->opened_at->toIso8601String(),
                    'closed_at' => $session->closed_at?->toIso8601String(),
                ];
            });

        CashMovement::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(static fn ($query) => $query->whereNotNull('note')->orWhereNotNull('actor_id'))
            ->orderBy('id')
            ->each(function (CashMovement $movement) use (&$records): void {
                $records[] = [
                    'record' => 'movement',
                    'id' => $movement->id,
                    'session_id' => $movement->session_id,
                    'type' => $movement->type->value,
                    'reference' => $movement->reference,
                    'note' => $movement->note,
                    'actor_id' => $movement->actor_id,
                    'occurred_at' => $movement->occurred_at->toIso8601String(),
                ];
            });

        return new PersonalDataExport('cash', $records);
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $cleared = CashSession::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->toBase()->update(['opened_by' => null, 'closed_by' => null, 'closing_note' => null])
            + CashMovement::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->toBase()->update(['note' => null, 'actor_id' => null]);

        return new ErasureOutcome('cash', anonymized: $cleared);
    }
}
