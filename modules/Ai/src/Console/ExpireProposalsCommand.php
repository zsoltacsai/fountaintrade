<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Console;

use FountainTrade\Ai\Services\ProposalPruner;
use Illuminate\Console\Command;

final class ExpireProposalsCommand extends Command
{
    public const string NAME = 'ft:ai:expire-proposals';

    protected $signature = self::NAME.'
        {--days= : Retention window of decided proposals in days instead of ai.proposals.retention_days}
        {--dry-run : Report the number of decided proposals that would be deleted, expire nothing}';

    protected $description = 'Expire the pending AI action proposals that ran out of time and delete the decided ones past the retention window';

    public function handle(ProposalPruner $pruner): int
    {
        $dryRun = $this->option('dry-run') === true;
        $days = $this->option('days') !== null ? (int) $this->option('days') : $pruner->configuredDays();

        if (! $dryRun) {
            $this->info(sprintf('Expired %d pending proposals.', $pruner->expire()));
        }

        if ($days <= 0) {
            $this->info('Proposal retention is disabled.');

            return self::SUCCESS;
        }

        $count = $pruner->prune($days, $dryRun);
        $this->info(sprintf('%s %d decided proposals older than %d days.', $dryRun ? 'Would delete' : 'Deleted', $count, $days));

        return self::SUCCESS;
    }
}
