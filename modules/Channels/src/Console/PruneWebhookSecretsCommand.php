<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Services\Webhooks;
use Illuminate\Console\Command;

final class PruneWebhookSecretsCommand extends Command
{
    public const string NAME = 'ft:channels:webhooks:prune';

    protected $signature = self::NAME;

    protected $description = 'Delete the previous webhook secret and key once their overlap has ended.';

    public function handle(Webhooks $webhooks): int
    {
        $this->info('Pruned '.$webhooks->pruneExpired().' connection(s).');

        return self::SUCCESS;
    }
}
