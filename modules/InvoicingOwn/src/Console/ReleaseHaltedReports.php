<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\InvoicingOwn\Reporting\HaltedTaxReports;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReleaseHaltedReports extends Command
{
    public const string NAME = 'ft:invoicing-own:release-halted';

    public const int MINIMUM_REASON_LENGTH = 10;

    protected $signature = self::NAME.' {--tenant= : The tenant whose halted reports are released} {--report= : Release only this report id} {--reason= : Why the release is needed (at least 10 characters)} {--by= : Who releases (default: the operating system user)}';

    protected $description = 'Put the halted tax authority reports of a tenant back into the queue after the cause of the halt was dealt with.';

    public function handle(ManagesTenantContext $tenants, HaltedTaxReports $halted, AuditLog $audit): int
    {
        $tenant = $this->option('tenant');
        $report = $this->option('report');
        $reason = is_string($this->option('reason')) ? trim((string) $this->option('reason')) : '';

        if (! is_string($tenant) || ! ctype_digit($tenant) || (int) $tenant < 1 || ($report !== null && (! ctype_digit((string) $report) || (int) $report < 1))) {
            $this->components->error('The tenant option is required and the tenant and report options must be positive integers.');

            return self::INVALID;
        }

        if (mb_strlen($reason) < self::MINIMUM_REASON_LENGTH) {
            $this->components->error(sprintf('The reason is required and must be at least %d characters.', self::MINIMUM_REASON_LENGTH));

            return self::INVALID;
        }

        $tenantId = (int) $tenant;
        $reportId = $report === null ? null : (int) $report;

        if (! DB::table('tenants')->where('id', $tenantId)->exists()) {
            $this->components->error('There is no such tenant.');

            return self::FAILURE;
        }

        $operator = is_string($this->option('by')) && trim((string) $this->option('by')) !== '' ? trim((string) $this->option('by')) : 'os:'.get_current_user();

        $released = $tenants->runAs($tenantId, function () use ($halted, $audit, $tenantId, $reportId, $operator, $reason): array {
            $released = $halted->release($tenantId, $reportId);

            if ($released !== []) {
                $audit->record(new AuditEntry(
                    action: 'invoicing-own.tax_report.released',
                    tenantId: $tenantId,
                    actorId: null,
                    subjectType: 'tenant',
                    subjectId: $tenantId,
                    context: ['released' => count($released), 'report_ids' => $released, 'source' => 'operator', 'operator' => $operator, 'reason' => $reason],
                    occurredAt: now()->toImmutable(),
                ));
            }

            return $released;
        });

        if ($released === []) {
            $this->components->warn($reportId === null ? 'The tenant has no halted report.' : 'The report is not halted or does not belong to the tenant.');

            return $reportId === null ? self::SUCCESS : self::FAILURE;
        }

        $this->components->info(sprintf('Released halted reports: %d (%s). They go out with the next processing run.', count($released), implode(', ', $released)));

        return self::SUCCESS;
    }
}
