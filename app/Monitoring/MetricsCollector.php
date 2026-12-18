<?php

declare(strict_types=1);

namespace App\Monitoring;

use Closure;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\QueueManager;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class MetricsCollector
{
    /**
     * @param  list<string>  $queues
     * @param  (Closure(): InvoicingOperations)|null  $invoicing
     */
    public function __construct(
        private QueueManager $manager,
        private SchedulerHeartbeat $heartbeat,
        private ExceptionCounter $exceptions,
        private array $queues,
        private string $version,
        private int $exceptionWindow,
        private ?Closure $invoicing = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function collect(): array
    {
        $metrics = [
            'version' => $this->version,
            'queues' => $this->queueDepths(),
            'failed_jobs' => $this->failedJobs(),
            'scheduler_heartbeat_age_seconds' => $this->heartbeat->ageSeconds(),
            'exceptions' => [
                'window_minutes' => $this->exceptionWindow,
                'count' => $this->exceptions->lastMinutes($this->exceptionWindow),
            ],
        ];

        $invoicing = $this->invoicing();

        if ($invoicing !== null) {
            $metrics['invoicing'] = $invoicing;
        }

        return $metrics;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function invoicing(): ?array
    {
        try {
            return $this->invoicing === null ? null : ($this->invoicing)()->metrics();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, array{pending: int|null, delayed: int|null, reserved: int|null}>
     */
    private function queueDepths(): array
    {
        $depths = [];

        try {
            $connection = $this->manager->connection();
        } catch (Throwable) {
            $connection = null;
        }

        foreach ($this->queues as $queue) {
            $depths[$queue] = match (true) {
                $connection instanceof RedisQueue => $this->redisDepth($connection, $queue),
                $connection instanceof DatabaseQueue => $this->databaseDepth($connection, $queue),
                default => ['pending' => null, 'delayed' => null, 'reserved' => null],
            };
        }

        return $depths;
    }

    /**
     * @return array{pending: int|null, delayed: int|null, reserved: int|null}
     */
    private function redisDepth(RedisQueue $connection, string $queue): array
    {
        try {
            $name = $connection->getQueue($queue);
            $redis = $connection->getConnection();

            return [
                'pending' => (int) $redis->command('llen', [$name]),
                'delayed' => (int) $redis->command('zcard', [$name.':delayed']),
                'reserved' => (int) $redis->command('zcard', [$name.':reserved']),
            ];
        } catch (Throwable) {
            return ['pending' => null, 'delayed' => null, 'reserved' => null];
        }
    }

    /**
     * @return array{pending: int|null, delayed: int|null, reserved: int|null}
     */
    private function databaseDepth(DatabaseQueue $connection, string $queue): array
    {
        try {
            $now = time();
            $row = $connection->getDatabase()
                ->table((string) config('queue.connections.'.$this->manager->getDefaultDriver().'.table', 'jobs'))
                ->where('queue', $queue)
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 ELSE 0 END), 0) AS pending_jobs, '
                    .'COALESCE(SUM(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 ELSE 0 END), 0) AS delayed_jobs, '
                    .'COALESCE(SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS reserved_jobs',
                    [$now, $now],
                )
                ->first();

            return [
                'pending' => (int) ($row->pending_jobs ?? 0),
                'delayed' => (int) ($row->delayed_jobs ?? 0),
                'reserved' => (int) ($row->reserved_jobs ?? 0),
            ];
        } catch (Throwable) {
            return ['pending' => null, 'delayed' => null, 'reserved' => null];
        }
    }

    private function failedJobs(): ?int
    {
        try {
            return DB::table('failed_jobs')->count();
        } catch (Throwable) {
            return null;
        }
    }
}
