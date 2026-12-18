<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\InvoicingOwn\Deadlines\DeadlineThresholds;
use FountainTrade\InvoicingOwn\Deadlines\InvalidDeadlineThresholds;
use FountainTrade\InvoicingOwn\Deadlines\ReportDeadlineMonitor;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;
use Throwable;

final class CheckReportingDeadlines extends Command
{
    public const string NAME = 'ft:invoicing-own:check-deadlines';

    protected $signature = self::NAME;

    protected $description = 'Warn about tax authority reports that are stuck on the own side, block new invoices after the deadline and release the block when the reports are settled.';

    public function handle(ManagesTenantContext $tenants, ReportDeadlineMonitor $monitor, AuditLog $audit, LoggerInterface $logger): int
    {
        try {
            $thresholds = DeadlineThresholds::fromConfig();
        } catch (InvalidDeadlineThresholds $exception) {
            $this->components->error(sprintf('The deadline thresholds are invalid (%s); nothing was checked.', $exception->key));
            $logger->critical('invoicing-own.deadline.configuration_invalid', ['key' => $exception->key]);

            return self::FAILURE;
        }

        $raised = 0;
        $failed = 0;
        $now = CarbonImmutable::now();

        $tenants->forEachTenant(function (string $tenantId) use ($monitor, $thresholds, $audit, $logger, $now, &$raised, &$failed): void {
            try {
                $raised += count($monitor->check((int) $tenantId, $now, $thresholds));
            } catch (Throwable $exception) {
                $failed++;
                $this->recordFailure((int) $tenantId, $exception, $audit, $logger);
            }
        });

        $this->components->info(sprintf('Deadline alerts raised: %d.', $raised));

        if ($failed > 0) {
            $this->components->error(sprintf('The deadline check failed for %d tenant(s).', $failed));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function recordFailure(int $tenantId, Throwable $exception, AuditLog $audit, LoggerInterface $logger): void
    {
        $logger->error('invoicing-own.deadline.check_failed', ['tenant_id' => $tenantId, 'error' => $exception::class]);

        try {
            $audit->record(new AuditEntry(
                action: 'invoicing-own.deadline.check_failed',
                tenantId: $tenantId,
                subjectType: 'tenant',
                subjectId: $tenantId,
                context: ['error' => $exception::class],
                occurredAt: CarbonImmutable::now(),
            ));
        } catch (Throwable) {
            $logger->error('invoicing-own.deadline.check_failed_unrecorded', ['tenant_id' => $tenantId]);
        }
    }
}
