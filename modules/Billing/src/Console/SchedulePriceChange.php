<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\PriceChange\InvalidPriceChange;
use FountainTrade\Billing\PriceChange\PriceChangeScheduler;
use Illuminate\Console\Command;

final class SchedulePriceChange extends Command
{
    public const string NAME = 'ft:billing:price-change:schedule';

    protected $signature = self::NAME.' {version : The active price version the subscribers move to} {--reason= : Why the prices change} {--dry-run : Only count what would be scheduled}';

    protected $description = 'Notify paying workspaces about a price increase and schedule the repricing for the next billing cycle at least 30 days ahead.';

    public function handle(PriceChangeScheduler $scheduler): int
    {
        $reason = trim((string) $this->option('reason'));

        if ($reason === '' || ! ctype_digit((string) $this->argument('version'))) {
            $this->components->error('A numeric version and a --reason are required.');

            return self::INVALID;
        }

        try {
            $result = $scheduler->schedule((int) $this->argument('version'), $reason, null, (bool) $this->option('dry-run'));
        } catch (InvalidPriceChange $exception) {
            $this->components->error($exception->reason === InvalidPriceChange::DISABLED
                ? 'The billing.price-change flag is off.'
                : 'The version is not the active price version.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('%s: %d.', $this->option('dry-run') ? 'Would be scheduled' : 'Scheduled', $result['scheduled']));

        foreach ($result['skipped'] as $reasonKey => $count) {
            $this->line(sprintf('  skipped %s: %d', $reasonKey, $count));
        }

        return self::SUCCESS;
    }
}
