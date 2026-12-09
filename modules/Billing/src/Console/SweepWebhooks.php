<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Payments\StuckWebhookSweeper;
use Illuminate\Console\Command;

final class SweepWebhooks extends Command
{
    public const string NAME = 'ft:billing:payments:sweep';

    protected $signature = self::NAME;

    protected $description = 'Dispatch webhook events that stayed in the received state.';

    public function handle(StuckWebhookSweeper $sweeper): int
    {
        $this->components->info(sprintf('Webhook events dispatched again: %d.', $sweeper->sweep(CarbonImmutable::now())));

        return self::SUCCESS;
    }
}
