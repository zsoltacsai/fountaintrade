<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Console;

use FountainTrade\Ai\Services\ToolCallPruner;
use Illuminate\Console\Command;

final class PruneToolCallsCommand extends Command
{
    public const string NAME = 'ft:ai:prune-calls';

    protected $signature = self::NAME.'
        {--days= : Retention window in days instead of ai.calls.retention_days}
        {--dry-run : Report the number of rows that would be deleted}';

    protected $description = 'Delete the AI tool call log rows older than the retention window';

    public function handle(ToolCallPruner $pruner): int
    {
        $days = $this->option('days') !== null ? (int) $this->option('days') : $pruner->configuredDays();

        if ($days <= 0) {
            $this->info('Tool call log retention is disabled.');

            return self::SUCCESS;
        }

        $dryRun = $this->option('dry-run') === true;
        $count = $pruner->prune($days, $dryRun);

        $this->info(sprintf('%s %d tool call log rows older than %d days.', $dryRun ? 'Would delete' : 'Deleted', $count, $days));

        return self::SUCCESS;
    }
}
