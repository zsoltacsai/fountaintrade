<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final readonly class BillingoConfigurationAudit
{
    public function __construct(
        private AuditLog $audit,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @param  array<string, string|int|null>  $context
     */
    public function record(string $action, ?int $actorId, string $subjectType, int|string $subjectId, array $context = []): void
    {
        $tenantId = $this->tenantContext->currentTenantId();

        $this->audit->record(new AuditEntry(
            action: 'invoicing.billingo.'.$action,
            tenantId: $tenantId === null ? null : (int) $tenantId,
            actorId: $actorId,
            actorType: $actorId === null ? null : 'user',
            subjectType: $subjectType,
            subjectId: $subjectId,
            context: $context,
        ));
    }
}
