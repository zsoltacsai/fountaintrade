<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;

final readonly class ReleaseHaltedTaxReports
{
    public function __construct(private ManagesTenantContext $tenants, private AuditLog $audit) {}

    public function handle(NavTechnicalUserCredentialsChanged $event): void
    {
        if ($event->set === [] && $event->changed === []) {
            return;
        }

        $this->tenants->runAs($event->tenantId, function () use ($event): void {
            $released = $this->release($event->tenantId);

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

    private function release(int $tenantId): int
    {
        $released = 0;

        foreach (OwnTaxReport::query()->where('tenant_id', $tenantId)->where('status', TaxReportingState::Halted)->get() as $report) {
            $report->forceFill([
                'status' => $report->resume_status ?? TaxReportingState::AwaitingResult,
                'resume_status' => null,
                'next_attempt_at' => now(),
            ])->save();
            $released++;
        }

        return $released;
    }
}
