<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Queue;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

final class TenantFairness
{
    private const int DEFAULT_CONCURRENCY = 2;

    private const int DEFAULT_PER_MINUTE = 120;

    private const int DEFAULT_RELEASE_DELAY = 15;

    private const int DEFAULT_SLOT_TTL = 900;

    public function __construct(
        private readonly ?int $concurrency = null,
        private readonly ?int $perMinute = null,
    ) {}

    public function handle(object $job, Closure $next): void
    {
        $tenantId = $job instanceof TenantAware ? $job->tenantId() : null;

        if ($tenantId === null) {
            $next($job);

            return;
        }

        $queue = $this->queueName($job);
        [$concurrency, $perMinute] = $this->limits($queue);
        $delay = $this->releaseDelay();

        $rateKey = sprintf('tenant-fair:rate:%s:%s', $queue, $tenantId);

        if ($perMinute > 0 && RateLimiter::tooManyAttempts($rateKey, $perMinute)) {
            $this->postpone($job, max($delay, RateLimiter::availableIn($rateKey)));

            return;
        }

        $slot = $concurrency > 0 ? $this->acquire($queue, $tenantId, $concurrency) : '';

        if ($slot === null) {
            $this->postpone($job, $delay);

            return;
        }

        if ($perMinute > 0) {
            RateLimiter::hit($rateKey, 60);
        }

        try {
            $next($job);
        } finally {
            if ($slot !== '') {
                $this->store()->forget($slot);
            }
        }
    }

    private function acquire(string $queue, int|string $tenantId, int $concurrency): ?string
    {
        $ttl = (int) config('queues.tenant_fairness.slot_ttl', self::DEFAULT_SLOT_TTL);

        for ($index = 0; $index < $concurrency; $index++) {
            $key = sprintf('tenant-fair:slot:%s:%s:%d', $queue, $tenantId, $index);

            if ($this->store()->add($key, 1, $ttl)) {
                return $key;
            }
        }

        return null;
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
