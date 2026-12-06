<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\ConnectionInterface;

final class PrunePrivateApiCalls extends Command
{
    public const string NAME = 'ft:private-api:prune-calls';

    private const int CHUNK_SIZE = 1000;

    protected $signature = 'ft:private-api:prune-calls
        {--days= : Retention window in days instead of invoicing.private_api.call_retention_days}
        {--dry-run : Report the number of rows that would be deleted}';

    protected $description = 'Delete the call log rows older than the retention window';

    public function handle(ConfigRepository $config, ConnectionInterface $database): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) $config->get('invoicing.private_api.call_retention_days', 180);

        if ($days <= 0) {
            $this->info('Call log retention is disabled.');

            return self::SUCCESS;
        }

        $cutoff = CarbonImmutable::now()->subDays($days)->format('Y-m-d H:i:s');
        $query = static fn () => $database->table('invoicing_api_calls')->where('occurred_at', '<', $cutoff);

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would delete %d call log rows older than %s.', $query()->count(), $cutoff));

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $ids = $query()->orderBy('id')->limit(self::CHUNK_SIZE)->pluck('id')->all();

            if ($ids !== []) {
                $deleted += $database->table('invoicing_api_calls')->whereIn('id', $ids)->delete();
            }
        } while (count($ids) === self::CHUNK_SIZE);

        $this->info(sprintf('Deleted %d call log rows older than %s.', $deleted, $cutoff));

        return self::SUCCESS;
    }
}
