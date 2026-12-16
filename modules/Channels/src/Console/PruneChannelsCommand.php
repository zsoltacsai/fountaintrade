<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Services\ChannelsPruner;
use Illuminate\Console\Command;

final class PruneChannelsCommand extends Command
{
    public const string NAME = 'ft:channels:prune';

    protected $signature = self::NAME.' {--dry-run : Only count what would be deleted}';

    protected $description = 'Delete inbound events and finished sync runs past their retention.';

    public function handle(ChannelsPruner $pruner): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $pruner->prune($dryRun);

        $this->info(($dryRun ? 'Would delete ' : 'Deleted ').$result['inbound_events'].' inbound event(s) and '.$result['sync_runs'].' sync run(s).');

        return self::SUCCESS;
    }
}
