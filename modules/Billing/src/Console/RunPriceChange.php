<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\PriceChange\PriceChangeApplier;
use Illuminate\Console\Command;

final class RunPriceChange extends Command
{
    public const string NAME = 'ft:billing:price-change:run';

    protected $signature = self::NAME;

    protected $description = 'Send the pending price change notices and reprice the subscriptions whose billing cycle turns.';

    public function handle(PriceChangeApplier $applier): int
    {
        $result = $applier->run();

        $this->components->info(sprintf(
            'Notified: %d, applied: %d, skipped: %d, deferred: %d, failed: %d.',
            $result['notified'],
            $result['applied'],
            $result['skipped'],
            $result['deferred'],
            $result['failed'],
        ));

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
