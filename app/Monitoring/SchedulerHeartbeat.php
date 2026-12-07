<?php

declare(strict_types=1);

namespace App\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

final readonly class SchedulerHeartbeat
{
    public const string KEY = 'monitoring.scheduler.heartbeat';

    public function __construct(private Repository $cache) {}

    public function beat(): void
    {
        $this->cache->forever(self::KEY, CarbonImmutable::now()->getTimestamp());
    }

    public function ageSeconds(): ?int
    {
        try {
            $timestamp = $this->cache->get(self::KEY);
        } catch (Throwable) {
            return null;
        }

        return is_int($timestamp) ? max(0, CarbonImmutable::now()->getTimestamp() - $timestamp) : null;
    }
}
