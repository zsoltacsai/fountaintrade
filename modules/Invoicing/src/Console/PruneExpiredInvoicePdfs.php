<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Invoices\ExpiredInvoicePdfPruner;
use Illuminate\Console\Command;

final class PruneExpiredInvoicePdfs extends Command
{
    public const string NAME = 'ft:invoicing:prune-pdfs';

    protected $signature = 'ft:invoicing:prune-pdfs {--dry-run : Report the number of PDFs that would be deleted}';

    protected $description = 'Delete the stored PDFs of platform invoices after the configured retention period, unless a legal hold is set';

    public function handle(ExpiredInvoicePdfPruner $pruner): int
    {
        $result = $pruner->prune(CarbonImmutable::now(), $this->option('dry-run') === true);

        if ($result['refused'] !== null) {
            $this->error(sprintf('Nothing was deleted: the platform invoice retention settings are invalid (%s).', $result['refused']));

            return self::FAILURE;
        }

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would delete %d expired invoice PDFs.', $result['expired']));

            return self::SUCCESS;
        }

        $this->info(sprintf('Deleted %d expired invoice PDFs, %d skipped.', $result['pruned'], $result['failed']));

        foreach ($result['reasons'] as $reason => $count) {
            $this->warn(sprintf('Skipped %d: %s.', $count, $reason));
        }

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
