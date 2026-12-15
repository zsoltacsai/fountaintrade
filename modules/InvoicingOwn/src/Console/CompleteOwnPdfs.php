<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use FountainTrade\InvoicingOwn\Pdf\PendingOwnPdfs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CompleteOwnPdfs extends Command
{
    public const string NAME = 'ft:invoicing-own:complete-pdf';

    public const int MAXIMUM_BUDGET_SECONDS = 60;

    protected $signature = self::NAME.' {--document= : Complete only this document id} {--tenant= : Complete only this tenant id} {--limit=100 : Maximum number of documents per run} {--max-seconds= : Do not start a new document after this many seconds (1-60, default from the configuration)} {--approve-renderer-change : Render with the running renderer version although it differs from the recorded one (needs --document and --reason)} {--reason= : Operator reason for the approved renderer change}';

    protected $description = 'Continue the interrupted first PDF rendering of issued own documents that have no stored PDF yet.';

    public function handle(PendingOwnPdfs $pending, OwnDocumentPdf $pdf, ManagesTenantContext $tenants): int
    {
        $document = $this->numericOption('document');
        $tenant = $this->numericOption('tenant');
        $limit = $this->numericOption('limit') ?? 100;
        $approve = $this->option('approve-renderer-change') === true;
        $reason = is_string($this->option('reason')) ? trim((string) $this->option('reason')) : '';

        $budget = $this->numericOption('max-seconds') ?? (int) config('invoicing-own.pdf.completion_budget_seconds');

        if ($document === false || $tenant === false || $limit === false || $limit < 1 || $limit > 1000 || $budget === false || $budget < 1 || $budget > self::MAXIMUM_BUDGET_SECONDS) {
            $this->components->error('The document, tenant, limit and max-seconds options must be positive integers (limit at most 1000, max-seconds at most 60).');

            return self::INVALID;
        }

        if ($approve && ($document === null || mb_strlen($reason) < 10)) {
            $this->components->error('An approved renderer change needs --document and a --reason of at least 10 characters.');

            return self::INVALID;
        }

        $stored = $skipped = $failed = 0;
        $minimumAge = $document === null ? (int) config('invoicing-own.pdf.pending_min_age_seconds') : 0;

        $startedAt = hrtime(true);

        foreach ($pending->olderThan($minimumAge, $limit, $tenant, $document) as $row) {
            if ((hrtime(true) - $startedAt) / 1_000_000_000 >= $budget) {
                break;
            }

            try {
                $completion = $tenants->runAs($row['tenant_id'], static fn () => $pdf->complete($row['id'], $approve, null, $approve ? $reason : null));
            } catch (Throwable $failure) {
                $failed++;
                Log::error('invoicing-own.pdf.completion_failed', ['document_id' => $row['id'], 'tenant_id' => $row['tenant_id'], 'exception' => $failure::class]);

                continue;
            }

            $completion->hasPdf() ? $stored++ : $skipped++;
        }

        $remaining = $pending->count();
        $oldest = $pending->oldestAgeSeconds();
        $alertAfter = (int) config('invoicing-own.pdf.pending_alert_minutes') * 60;

        $this->components->info(sprintf('Own PDFs: %d completed, %d held back, %d failed; %d still pending, oldest %s s.', $stored, $skipped, $failed, $remaining, $oldest ?? 0));

        if ($oldest !== null && $oldest >= $alertAfter) {
            Log::critical('invoicing-own.pdf.pending_stale', ['pending' => $remaining, 'oldest_seconds' => $oldest]);

            return self::FAILURE;
        }

        return $failed === 0 && $skipped === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function numericOption(string $name): int|false|null
    {
        $value = $this->option($name);

        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : false;
    }
}
