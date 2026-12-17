<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Services\ConnectionAlerts;
use Illuminate\Console\Command;

final class SendConnectionAlertsCommand extends Command
{
    public const string NAME = 'ft:channels:alerts';

    protected $signature = self::NAME;

    protected $description = 'Notify the owners about connections that need attention (at most one notice per connection and kind per interval).';

    public function handle(ConnectionAlerts $alerts): int
    {
        $this->info('Sent '.$alerts->send().' notice(s).');

        return self::SUCCESS;
    }
}
