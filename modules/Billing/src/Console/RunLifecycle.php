<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Lifecycle\LifecycleRunner;
use FountainTrade\Billing\Trial\TrialClaims;
use Illuminate\Console\Command;

final class RunLifecycle extends Command
{
    public const string NAME = 'ft:billing:lifecycle:run';

    public const array FLAGS = ['billing.subscriptions', 'billing.trial', 'billing.enforcement'];

    protected $signature = self::NAME;

    protected $description = 'Expire trials, comped periods and grace periods and send the lifecycle reminders.';

    public function handle(LifecycleRunner $runner, TrialClaims $claims): int
    {
        $now = CarbonImmutable::now();
        $result = $runner->run($now);
        $pruned = $claims->prune($now);

        $this->components->info(sprintf(
            'Trials expired: %d, comped ended: %d, grace ended: %d, reminders: %d, claims pruned: %d.',
            $result['trials_expired'],
            $result['comps_expired'],
            $result['grace_expired'],
            $result['reminders'],
            $pruned,
        ));

        return self::SUCCESS;
    }
}
