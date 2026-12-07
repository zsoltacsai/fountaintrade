<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Queue;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class TenantFairness
{
    private const int DEFAULT_CONCURRENCY = 2;

    private const int DEFAULT_PER_MINUTE = 120;

    private const int DEFAULT_RELEASE_DELAY = 15;

    private const int DEFAULT_SLOT_TTL = 900;

    private const int SLOT_TTL_MARGIN = 60;

    public function __construct(
        private readonly ?int $concurrency = null,
        private readonly ?int $perMinute = null,
    ) {}

    public function handle(object $job, Closure $next): void
    {
        $tenantId = $job instanceof TenantAware ? $job->tenantId() : null;

        if ($tenantId === null || $this->runsSynchronously($job)) {
            $next($job);

            return;
        }

        $queue = $this->queueName($job);
        [$concurrency, $perMinute] = $this->limits($queue);
        $delay = $this->releaseDelay();

        $slot = $concurrency > 0 ? $this->acquire($queue, $tenantId, $concurrency, $this->slotTtl($job)) : '';

        if ($slot === null) {
            $this->postpone($job, $delay);

            return;
        }

        try {
            $retryAfter = 0;

            if ($perMinute > 0 && ! $this->withinRate($queue, $tenantId, $perMinute, $retryAfter)) {
                $this->postpone($job, max($delay, $retryAfter));

                return;
            }

            $next($job);
        } finally {
            if ($slot !== '') {
                $this->free($slot, $queue, $tenantId);
            }
        }
    }

    private function runsSynchronously(object $job): bool
    {
        return isset($job->job) && $job->job instanceof SyncJob;
    }

    private function acquire(string $queue, int|string $tenantId, int $concurrency, int $ttl): ?string
    {
        for ($index = 0; $index < $concurrency; $index++) {
            $key = sprintf('tenant-fair:slot:%s:%s:%d', $queue, $tenantId, $index);

            if ($this->store()->add($key, 1, $ttl)) {
                return $key;
            }
        }

        return null;
    }

    private function free(string $slot, string $queue, int|string $tenantId): void
    {
        if ($this->store()->pull($slot) === null) {
            Log::warning('The tenant fairness slot expired before the job finished; raise the job timeout or QUEUE_FAIRNESS_SLOT_TTL.', [
                'queue' => $queue,
                'tenant_id' => $tenantId,
            ]);
        }
    }

    private function withinRate(string $queue, int|string $tenantId, int $perMinute, int &$retryAfter): bool
    {
        $now = now()->getTimestamp();
        $key = sprintf('tenant-fair:rate:%s:%s:%d', $queue, $tenantId, intdiv($now, 60));

        $this->store()->add($key, 0, 120);
        $count = $this->store()->increment($key);

        if (! is_int($count) || $count <= $perMinute) {
            return true;
        }

        $this->store()->decrement($key);
        $retryAfter = 60 - ($now % 60);

        return false;
    }

    private function slotTtl(object $job): int
    {
        $configured = (int) config('queues.tenant_fairness.slot_ttl', self::DEFAULT_SLOT_TTL);
        $timeout = property_exists($job, 'timeout') && is_int($job->timeout) ? $job->timeout : 0;

        return max($configured, $timeout + self::SLOT_TTL_MARGIN);
    }

    private function postpone(object $job, int $seconds): void
    {
        if (method_exists($job, 'release')) {
            $job->release($seconds);
        }
    }

    private function queueName(object $job): string
    {
        $queue = null;

        if (isset($job->job) && is_object($job->job) && method_exists($job->job, 'getQueue')) {
            $queue = $job->job->getQueue();
        }

        $queue ??= $job->queue ?? null;

        return is_string($queue) && $queue !== '' ? $queue : QueueName::Default->value;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function limits(string $queue): array
    {
        $defaults = (array) config('queues.tenant_fairness.default', []);
        $specific = (array) config('queues.tenant_fairness.queues.'.$queue, []);

        return [
            $this->concurrency ?? (int) ($specific['concurrency'] ?? $defaults['concurrency'] ?? self::DEFAULT_CONCURRENCY),
            $this->perMinute ?? (int) ($specific['per_minute'] ?? $defaults['per_minute'] ?? self::DEFAULT_PER_MINUTE),
        ];
    }

    private function releaseDelay(): int
    {
        return max(1, (int) config('queues.tenant_fairness.release_delay', self::DEFAULT_RELEASE_DELAY));
    }

    private function store(): Repository
    {
        return Cache::store();
    }
}
