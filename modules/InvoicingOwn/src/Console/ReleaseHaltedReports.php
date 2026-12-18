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

    public const int MAXIMUM_REASON_LENGTH = 500;

    public const int MAXIMUM_OPERATOR_LENGTH = 64;

    protected $signature = self::NAME.' {--tenant= : The tenant whose halted reports are released} {--report= : Release only this report id} {--reason= : Why the release is needed, 10 to 500 characters, without passwords, keys or customer personal data} {--by= : Who releases, up to 64 characters of letters, digits and . _ : @ - (default: the operating system user)}';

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

        if (mb_strlen($reason) < self::MINIMUM_REASON_LENGTH || mb_strlen($reason) > self::MAXIMUM_REASON_LENGTH || preg_match('/[\x00-\x1F\x7F]/u', $reason) === 1) {
            $this->components->error(sprintf('The reason is required, must be %d to %d characters and must not contain control characters or line breaks. Do not put passwords, keys or customer personal data into it.', self::MINIMUM_REASON_LENGTH, self::MAXIMUM_REASON_LENGTH));

            return self::INVALID;
        }

        $by = $this->option('by');

        if ($by !== null && (preg_match('/^[A-Za-z0-9._:@-]{1,'.self::MAXIMUM_OPERATOR_LENGTH.'}$/D', $by) !== 1)) {
            $this->components->error(sprintf('The operator must be 1 to %d characters of letters, digits and . _ : @ - only.', self::MAXIMUM_OPERATOR_LENGTH));

            return self::INVALID;
        }

        $tenantId = (int) $tenant;
        $reportId = $report === null ? null : (int) $report;

        if (! DB::table('tenants')->where('id', $tenantId)->exists()) {
            $this->components->error('There is no such tenant.');

            return self::FAILURE;
        }

        $operator = $by ?? 'os:'.substr((string) preg_replace('/[^A-Za-z0-9._:@-]/', '_', get_current_user()), 0, self::MAXIMUM_OPERATOR_LENGTH - 3);

        $released = $tenants->runAs($tenantId, static fn (): array => DB::transaction(function () use ($halted, $audit, $tenantId, $reportId, $operator, $reason): array {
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
        }));

        if ($released === []) {
            $this->components->warn($reportId === null ? 'The tenant has no halted report.' : 'The report is not halted or does not belong to the tenant.');

            return $reportId === null ? self::SUCCESS : self::FAILURE;
        }

        $this->components->info(sprintf('Released halted reports: %d (%s). They go out with the next processing run.', count($released), implode(', ', $released)));

        return self::SUCCESS;
    }
}
