<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\QueueManager;
use Illuminate\Queue\RedisQueue;

final class QueueIdle extends Command
{
    public const int BUSY = 1;

    protected $signature = 'ft:queue:idle {--queue=* : Queues to check (default: health.critical_queues)}';

    protected $description = 'Exit with 0 when no job of the critical queues is running, 1 otherwise';

    public function handle(QueueManager $manager): int
    {
        /** @var list<string> $queues */
        $queues = $this->option('queue') ?: config('health.critical_queues');
        $connection = $manager->connection();
        $busy = false;

        foreach ($queues as $queue) {
            $running = match (true) {
                $connection instanceof RedisQueue => (int) $connection->getConnection()->command('zcard', [$connection->getQueue($queue).':reserved']),
                $connection instanceof DatabaseQueue => $connection->getDatabase()
                    ->table((string) config('queue.connections.'.$manager->getDefaultDriver().'.table', 'jobs'))
                    ->where('queue', $queue)
                    ->whereNotNull('reserved_at')
                    ->count(),
                default => 0,
            };

            $this->line(sprintf('%s %d', $queue, $running));
            $busy = $busy || $running > 0;
        }

        return $busy ? self::BUSY : self::SUCCESS;
    }
}
