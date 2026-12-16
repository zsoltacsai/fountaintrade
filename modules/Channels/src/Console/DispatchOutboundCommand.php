<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Services\OutboundScheduler;
use Illuminate\Console\Command;

final class DispatchOutboundCommand extends Command
{
    public const string NAME = 'ft:channels:dispatch';

    protected $signature = self::NAME;

    protected $description = 'Queue the outbound stock sync of every connection that has due items.';

    public function handle(OutboundScheduler $scheduler): int
    {
        $this->info('Queued '.$scheduler->dispatchDue().' connection run(s).');

        return self::SUCCESS;
    }
}
