<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

final class PruneAuditLogs extends Command
{
    public const string NAME = 'ft:audit:prune';

    private const int CHUNK_SIZE = 1000;

    protected $signature = 'ft:audit:prune
        {--days= : Retention window in days instead of core_audit.retention_days}
        {--access-days= : Retention window of the personal data access entries instead of core_audit.access_retention_days}
        {--dry-run : Report the number of entries that would be deleted}';

    protected $description = 'Delete the audit log entries older than the configured retention window';

    public function handle(ConfigRepository $config, DatabaseManager $database): int
    {
        $days = $this->retentionDays($config);
        $accessDays = $this->accessRetentionDays($config);

        if ($days <= 0) {
            $this->info('Audit log retention is disabled.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now();
        $cutoff = $now->subDays($days)->format('Y-m-d H:i:s');
        $accessCutoff = $now->subDays(max($accessDays, 1))->format('Y-m-d H:i:s');
        $accessPattern = PersonalDataAccessLog::ACTION_PREFIX.'%';
        $connection = $database->connection();
        $query = static fn () => $connection->table('core_audit_logs')->where(static function (Builder $builder) use ($accessDays, $cutoff, $accessCutoff, $accessPattern): void {
            $builder->where(static function (Builder $regular) use ($cutoff, $accessPattern): void {
                $regular->where('action', 'not like', $accessPattern)->where('occurred_at', '<', $cutoff);
            });

            if ($accessDays > 0) {
                $builder->orWhere(static function (Builder $access) use ($accessCutoff, $accessPattern): void {
                    $access->where('action', 'like', $accessPattern)->where('occurred_at', '<', $accessCutoff);
                });
            }
        });

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would delete %d audit log entries older than %s (personal data access entries: %s).', $query()->count(), $cutoff, $accessDays > 0 ? 'older than '.$accessCutoff : 'kept'));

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

            $deleted += $connection->table('core_audit_logs')->whereIn('id', $ids)->delete();
        }

        $this->info(sprintf('Deleted %d audit log entries older than %s (personal data access entries: %s).', $deleted, $cutoff, $accessDays > 0 ? 'older than '.$accessCutoff : 'kept'));

        return self::SUCCESS;
    }

    private function accessRetentionDays(ConfigRepository $config): int
    {
        $option = $this->option('access-days');

        if ($option !== null) {
            return is_numeric($option) ? (int) $option : -1;
        }

        $value = $config->get('core_audit.access_retention_days', 730);

        return is_numeric($value) ? (int) $value : 730;
    }

    private function retentionDays(ConfigRepository $config): int
    {
        $option = $this->option('days');

        if ($option !== null) {
            return is_numeric($option) ? (int) $option : -1;
        }

        $value = $config->get('core_audit.retention_days', 365);

        return is_numeric($value) ? (int) $value : 365;
    }
}
