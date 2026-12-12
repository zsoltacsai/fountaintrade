<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Models\PlatformSetting;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;
use Throwable;

final class SetGuaranteeWindow extends Command
{
    public const string NAME = 'ft:billing:price-lock:window';

    protected $signature = self::NAME.' {pilot_start : The first day of the pilot (YYYY-MM-DD)} {--months=6 : How long the early customer window stays open}';

    protected $description = 'Set the end of the early customer price guarantee window to the pilot start plus a number of months.';

    public function handle(LoggerInterface $logger): int
    {
        $months = (int) $this->option('months');

        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->argument('pilot_start'));
        } catch (Throwable) {
            $start = null;
        }

        if (! $start instanceof CarbonImmutable || $months < 1) {
            $this->components->error('A pilot start date in YYYY-MM-DD form and a positive --months are required.');

            return self::INVALID;
        }

        $until = $start->addMonthsNoOverflow($months)->endOfDay();

        PlatformSetting::query()->updateOrCreate(['key' => PriceLockManager::WINDOW_SETTING], ['value' => $until->toIso8601String()]);
        $logger->info('billing.price_lock.window_set', ['until' => $until->toDateString(), 'months' => $months]);

        $this->components->info(sprintf('The early customer window is open until %s.', $until->toDateString()));

        return self::SUCCESS;
    }
}
