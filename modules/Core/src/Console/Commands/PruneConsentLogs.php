<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;

final class PruneConsentLogs extends Command
{
    public const string NAME = 'ft:consent:prune';

    private const int CHUNK_SIZE = 1000;

    protected $signature = 'ft:consent:prune
        {--days= : Retention window in days instead of core_privacy.consent_retention_days}
        {--dry-run : Report the number of entries that would be deleted}';

    protected $description = 'Delete the consent log entries older than the configured retention window';

    public function handle(ConfigRepository $config, DatabaseManager $database): int
    {
        $days = $this->retentionDays($config);

        if ($days <= 0) {
            $this->info('Consent log retention is disabled.');

            return self::SUCCESS;
        }

        $cutoff = CarbonImmutable::now()->subDays($days)->format('Y-m-d H:i:s');
        $connection = $database->connection();
        $query = static fn () => $connection->table('core_consent_logs')->where('created_at', '<', $cutoff);

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would delete %d consent log entries older than %s.', $query()->count(), $cutoff));

            return self::SUCCESS;
        }

        $deleted = 0;

        while (true) {
            $ids = $query()->orderBy('id')->limit(self::CHUNK_SIZE)->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($ids === []) {
                break;
            }

            $deleted += $connection->table('core_consent_logs')->whereIn('id', $ids)->delete();
        }

        $this->info(sprintf('Deleted %d consent log entries older than %s.', $deleted, $cutoff));

        return self::SUCCESS;
    }

    private function retentionDays(ConfigRepository $config): int
    {
        $option = $this->option('days');

        if ($option !== null) {
            return is_numeric($option) ? (int) $option : -1;
        }

        $value = $config->get('core_privacy.consent_retention_days', 730);

        return is_numeric($value) ? (int) $value : 730;
    }
}
