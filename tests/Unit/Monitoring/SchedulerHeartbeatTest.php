<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Monitoring\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\TestCase;

final class SchedulerHeartbeatTest extends TestCase
{
    public function test_a_timestamp_stored_as_an_integer_gives_its_age(): void
    {
        $cache = new Repository(new ArrayStore);
        $cache->forever(SchedulerHeartbeat::KEY, CarbonImmutable::now()->getTimestamp() - 30);

        $age = (new SchedulerHeartbeat($cache))->ageSeconds();

        $this->assertGreaterThanOrEqual(30, $age);
        $this->assertLessThan(40, $age);
    }

    public function test_a_timestamp_returned_as_a_numeric_string_by_the_redis_cache_gives_its_age(): void
    {
        $cache = new Repository(new ArrayStore);
        $cache->forever(SchedulerHeartbeat::KEY, (string) (CarbonImmutable::now()->getTimestamp() - 45));

        $age = (new SchedulerHeartbeat($cache))->ageSeconds();

        $this->assertGreaterThanOrEqual(45, $age);
        $this->assertLessThan(55, $age);
    }

    public function test_a_missing_or_malformed_value_gives_no_age(): void
    {
        $cache = new Repository(new ArrayStore);
        $heartbeat = new SchedulerHeartbeat($cache);

        $this->assertNull($heartbeat->ageSeconds());

        $cache->forever(SchedulerHeartbeat::KEY, 'yesterday');
        $this->assertNull($heartbeat->ageSeconds());

        $cache->forever(SchedulerHeartbeat::KEY, '12.5');
        $this->assertNull($heartbeat->ageSeconds());
    }
}
