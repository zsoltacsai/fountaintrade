<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Privacy\ChunkedDeleter;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

final class PruneNotifications extends Command
{
    public const string NAME = 'ft:notifications:prune';

    protected $signature = 'ft:notifications:prune
        {--read-days= : Retention of read notifications instead of core_retention.notification_read_days}
        {--unread-days= : Retention of unread notifications instead of core_retention.notification_unread_days}
        {--dry-run : Report the number of notifications that would be deleted}';

    protected $description = 'Delete the read and the long unread notifications past their retention window';

    public function handle(ConfigRepository $config, DatabaseManager $database, ChunkedDeleter $deleter): int
    {
        $readDays = $this->days('read-days', $config->get('core_retention.notification_read_days', 90));
        $unreadDays = $this->days('unread-days', $config->get('core_retention.notification_unread_days', 365));

        if ($readDays <= 0 && $unreadDays <= 0) {
            $this->info('Notification retention is disabled.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now();
        $readCutoff = $now->subDays($readDays)->format('Y-m-d H:i:s');
        $unreadCutoff = $now->subDays($unreadDays)->format('Y-m-d H:i:s');
        $connection = $database->connection();

        $query = static function () use ($connection, $readDays, $unreadDays, $readCutoff, $unreadCutoff): Builder {
            return $connection->table('core_notifications')->where(static function (Builder $where) use ($readDays, $unreadDays, $readCutoff, $unreadCutoff): void {
                if ($readDays > 0) {
                    $where->orWhere(static fn (Builder $read) => $read->whereNotNull('read_at')->where('read_at', '<', $readCutoff));
                }

                if ($unreadDays > 0) {
                    $where->orWhere(static fn (Builder $unread) => $unread->whereNull('read_at')->where('created_at', '<', $unreadCutoff));
                }
            });
        };

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would delete %d notifications.', $deleter->count($query)));

            return self::SUCCESS;
        }

        $this->info(sprintf('Deleted %d notifications.', $deleter->delete($query)));

        return self::SUCCESS;
    }

    private function days(string $option, mixed $default): int
    {
        $value = $this->option($option) ?? $default;

        return is_numeric($value) ? (int) $value : 0;
    }
}
