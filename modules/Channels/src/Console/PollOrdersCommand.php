<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Services\OrderScheduler;
use Illuminate\Console\Command;

final class PollOrdersCommand extends Command
{
    public const string NAME = 'ft:channels:orders:poll';

    protected $signature = self::NAME;

    protected $description = 'Queue the order poll of every connection that is due.';

    public function handle(OrderScheduler $scheduler): int
    {
        $this->info('Queued '.$scheduler->dispatchDue().' order poll(s).');

        return self::SUCCESS;
    }
}
