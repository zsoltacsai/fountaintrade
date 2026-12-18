<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\InvoicingOwn\Reporting\HaltedTaxReports;

final readonly class ReleaseHaltedTaxReports
{
    public function __construct(private ManagesTenantContext $tenants, private AuditLog $audit, private HaltedTaxReports $halted) {}

    public function handle(NavTechnicalUserCredentialsChanged $event): void
    {
        if ($event->set === [] && $event->changed === []) {
            return;
        }

        $this->tenants->runAs($event->tenantId, function () use ($event): void {
            $released = count($this->halted->release($event->tenantId));

            if ($released > 0) {
                $this->audit->record(new AuditEntry(
                    action: 'invoicing-own.tax_report.released',
                    tenantId: $event->tenantId,
                    actorId: $event->actorId,
                    subjectType: 'tenant',
                    subjectId: $event->tenantId,
                    context: ['released' => $released, 'environment' => $event->environment],
                    occurredAt: now()->toImmutable(),
                ));
            }
        });
    }
}
