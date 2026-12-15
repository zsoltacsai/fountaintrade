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
            $stored = $this->cache->get(self::KEY);
        } catch (Throwable) {
            return null;
        }

        $timestamp = is_string($stored) && ctype_digit($stored) ? (int) $stored : $stored;

        return is_int($timestamp) ? max(0, CarbonImmutable::now()->getTimestamp() - $timestamp) : null;
    }
}
