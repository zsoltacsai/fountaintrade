<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Services\InboundLog;
use Illuminate\Console\Command;

final class MaintainInboundLogCommand extends Command
{
    public const string NAME = 'ft:channels:inbound:maintain';

    protected $signature = self::NAME;

    protected $description = 'Requeue inbound webhook events that were logged but never queued, and delete the ones past the retention.';

    public function handle(InboundLog $log): int
    {
        $this->info('Requeued '.$log->requeueStale().' event(s), deleted '.$log->prune().' old event(s).');

        return self::SUCCESS;
    }
}
