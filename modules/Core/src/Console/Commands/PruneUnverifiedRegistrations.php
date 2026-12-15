<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Registration\UnverifiedRegistrationPruner;
use Illuminate\Console\Command;

final class PruneUnverifiedRegistrations extends Command
{
    public const string NAME = 'ft:registrations:prune-unverified';

    protected $signature = 'ft:registrations:prune-unverified
        {--dry-run : Count the registrations that would be removed, without changing anything}';

    protected $description = 'Remove accounts, and the workspaces only they belong to, whose email address was not verified in time';

    public function handle(UnverifiedRegistrationPruner $pruner): int
    {
        $dryRun = $this->option('dry-run') === true;
        $result = $pruner->prune(dryRun: $dryRun);

        $this->info(sprintf(
            $dryRun
                ? '%d unverified registration(s) would be removed, %d skipped.'
                : 'Removed %d unverified registration(s), skipped %d.',
            $result['expired'],
            $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
