<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class PrivateApiAudit
{
    public function __construct(
        private AuditLog $audit,
        private ManagesTenantContext $context,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(string $action, ?int $administratorId, string $subjectType, int $subjectId, int $targetTenantId, array $context): void
    {
        $entry = new AuditEntry(
            action: 'invoicing.private_api.'.$action,
            tenantId: null,
            actorId: $administratorId,
            subjectType: $subjectType,
            subjectId: $subjectId,
            context: ['target_tenant_id' => $targetTenantId, ...$context],
        );

        $this->context->runAs(null, fn () => $this->audit->record($entry));
    }
}
