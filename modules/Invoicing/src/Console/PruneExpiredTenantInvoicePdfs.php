<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Invoices\ExpiredTenantInvoicePdfPruner;
use Illuminate\Console\Command;

final class PruneExpiredTenantInvoicePdfs extends Command
{
    public const string NAME = 'ft:invoicing:prune-tenant-pdfs';

    protected $signature = 'ft:invoicing:prune-tenant-pdfs {--dry-run : Report the number of PDFs that would be deleted}';

    protected $description = 'Delete the stored invoice PDFs of the erased workspaces once the export window after the erasure has passed, unless a legal hold is set';

    public function handle(ExpiredTenantInvoicePdfPruner $pruner): int
    {
        $result = $pruner->prune(CarbonImmutable::now(), $this->option('dry-run') === true);

        if ($result['refused'] !== null) {
            $this->error(sprintf('Nothing was deleted: the invoice retention settings are invalid (%s).', $result['refused']));

            return self::FAILURE;
        }

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would delete %d invoice PDFs of %d erased workspace(s).', $result['expired'], $result['tenants']));

            return self::SUCCESS;
        }

        $this->info(sprintf('Deleted %d invoice PDFs of %d erased workspace(s), %d skipped.', $result['pruned'], $result['tenants'], $result['failed']));

        foreach ($result['reasons'] as $reason => $count) {
            $this->warn(sprintf('Skipped %d: %s.', $count, $reason));
        }

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
