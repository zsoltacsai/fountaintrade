<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\ReceiptDeadlineMonitor;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;
use Throwable;

final class CheckReceiptDeadlinesCommand extends Command
{
    public const string NAME = 'ft:receipt-data:check-deadlines';

    protected $signature = 'ft:receipt-data:check-deadlines';

    protected $description = 'Warn about NAV eNyugta daily reports that are not accepted and are close to or past the 3 calendar day deadline';

    public function handle(ManagesTenantContext $tenants, ReceiptDeadlineMonitor $monitor, AuditLog $audit, LoggerInterface $logger): int
    {
        $raised = 0;
        $failed = 0;
        $now = CarbonImmutable::now();

        $tenants->forEachTenant(function (string $tenantId) use ($monitor, $audit, $logger, $now, &$raised, &$failed): void {
            if (! NavReceiptEndpoint::productionAllowed()) {
                return;
            }

            try {
                $raised += count($monitor->check((int) $tenantId, $now));
            } catch (Throwable $exception) {
                $failed++;
                $this->recordFailure((int) $tenantId, $exception, $audit, $logger);
            }
        });

        $this->info(sprintf('Raised %d deadline alert(s).', $raised));

        if ($failed > 0) {
            $this->error(sprintf('The deadline check failed for %d tenant(s).', $failed));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function recordFailure(int $tenantId, Throwable $exception, AuditLog $audit, LoggerInterface $logger): void
    {
        $logger->error('receipt_data.deadline_check_failed', ['tenant_id' => $tenantId, 'error' => $exception::class]);

        try {
            $audit->record(new AuditEntry(
                action: 'receipt_data.deadline.check_failed',
                tenantId: $tenantId,
                subjectType: 'receipt_data_deadline_check',
                subjectId: (string) $tenantId,
                context: ['error' => $exception::class],
                occurredAt: CarbonImmutable::now(),
            ));
        } catch (Throwable) {
            $logger->error('receipt_data.deadline_check_audit_failed', ['tenant_id' => $tenantId]);
        }
    }
}
