<?php

declare(strict_types=1);

namespace LoadTest\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use LoadTest\Data\DataGenerator;
use LoadTest\Data\GenerationOptions;
use LoadTest\LoadTestGuard;

final class GenerateDaysCommand extends Command
{
    protected $signature = 'loadtest:generate-days
        {--tenant-ids= : Comma separated tenant ids this worker generates}
        {--tenants=500 : Number of tenants of the data set}
        {--days=365 : Days of sales history}
        {--sales-factor=1.0 : Multiplier for the daily sales of every tenant}
        {--products-factor=1.0 : Multiplier for the product count of every tenant}
        {--last-day= : Last day of the history (Y-m-d)}';

    protected $description = 'Generate the sales history of a set of tenants (worker of loadtest:generate)';

    protected $hidden = true;

    public function handle(ConnectionInterface $db, LoadTestGuard $guard): int
    {
        if (! $guard->allowsDestructiveWork()) {
            $this->error($guard->refusal());

            return self::FAILURE;
        }

        $tenantIds = array_values(array_filter(array_map('intval', explode(',', $this->stringOption('tenant-ids')))));

        if ($tenantIds === []) {
            $this->error('--tenant-ids is required.');

            return self::INVALID;
        }

        $options = new GenerationOptions(
            tenants: (int) $this->option('tenants'),
            days: (int) $this->option('days'),
            lastDay: CarbonImmutable::parse($this->stringOption('last-day'))->startOfDay(),
            salesFactor: (float) $this->option('sales-factor'),
            productsFactor: (float) $this->option('products-factor'),
        );

        $first = $tenantIds[0];

        (new DataGenerator($db))->generateDays($options, $tenantIds, function (string $phase, float $seconds) use ($first): void {
            $this->line(sprintf('[worker of tenant %d] %-12s %9.1f s', $first, $phase, $seconds));
        });

        return self::SUCCESS;
    }

    private function stringOption(string $name): string
    {
        $value = $this->option($name);

        return is_string($value) ? $value : '';
    }
}
