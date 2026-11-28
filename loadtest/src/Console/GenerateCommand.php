<?php

declare(strict_types=1);

namespace LoadTest\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use LoadTest\Data\DataGenerator;
use LoadTest\Data\GenerationOptions;
use LoadTest\LoadTestGuard;

final class GenerateCommand extends Command
{
    protected $signature = 'loadtest:generate
        {--tenants=500 : Number of tenants (70% small, 25% medium, 5% large)}
        {--days=365 : Days of sales history}
        {--sales-factor=1.0 : Multiplier for the daily sales of every tenant}
        {--products-factor=1.0 : Multiplier for the product count of every tenant}
        {--last-day= : Last day of the history (Y-m-d), default: yesterday}';

    protected $description = 'Generate the synthetic load-test data set (only in the loadtest environment)';

    public function handle(ConnectionInterface $db, LoadTestGuard $guard): int
    {
        if (! $guard->allowsDestructiveWork()) {
            $this->error($guard->refusal());

            return self::FAILURE;
        }

        $lastDay = $this->option('last-day');

        $options = new GenerationOptions(
            tenants: (int) $this->option('tenants'),
            days: (int) $this->option('days'),
            lastDay: is_string($lastDay) && $lastDay !== ''
                ? CarbonImmutable::parse($lastDay)->startOfDay()
                : CarbonImmutable::yesterday(),
            salesFactor: (float) $this->option('sales-factor'),
            productsFactor: (float) $this->option('products-factor'),
        );

        $this->call('migrate', ['--force' => true]);

        $started = microtime(true);

        (new DataGenerator($db))->generate($options, function (string $phase, float $seconds): void {
            $this->line(sprintf('%-16s %9.1f s', $phase, $seconds));
        });

        $this->info(sprintf('Generated in %.1f s', microtime(true) - $started));

        return self::SUCCESS;
    }
}
