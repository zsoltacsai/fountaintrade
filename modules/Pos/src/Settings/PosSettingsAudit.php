<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Settings;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final readonly class PosSettingsAudit
{
    public function __construct(private AuditLog $audit, private TenantContext $tenantContext) {}

    /**
     * @param  array<string, bool>  $changed
     */
    public function record(array $changed, ?int $actorId): void
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        if ($changed === [] || $tenantId <= 0) {
            return;
        }

        $this->audit->record(new AuditEntry(
            action: 'pos.settings.updated',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'pos_settings',
            subjectId: $tenantId,
            context: ['changed' => $changed],
            occurredAt: now()->toImmutable(),
        ));
    }

    /**
     * @param  array<string, bool>  $reviewed
     */
    public function recordUnchanged(array $reviewed, ?int $actorId): void
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        if ($reviewed === [] || $tenantId <= 0) {
            return;
        }

        $this->audit->record(new AuditEntry(
            action: 'pos.settings.reviewed',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'pos_settings',
            subjectId: $tenantId,
            context: ['unchanged' => $reviewed],
            occurredAt: now()->toImmutable(),
        ));
    }
}
