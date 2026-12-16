<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Unit;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Manufacturing\Support\TenantClock;
use PHPUnit\Framework\TestCase;

final class TenantClockTest extends TestCase
{
    public function test_the_day_follows_the_tenant_timezone_not_utc(): void
    {
        $clock = $this->clock('Europe/Budapest');

        $this->assertSame('2027-01-02', $clock->today(CarbonImmutable::parse('2027-01-01 23:30:00', 'UTC'))->toDateString());
        $this->assertSame('2027-01-01', $clock->today(CarbonImmutable::parse('2027-01-01 22:59:00', 'UTC'))->toDateString());
        $this->assertSame('2027-07-02', $clock->today(CarbonImmutable::parse('2027-07-01 22:00:00', 'UTC'))->toDateString());
        $this->assertSame('2027-07-01', $clock->today(CarbonImmutable::parse('2027-07-01 21:59:00', 'UTC'))->toDateString());
    }

    public function test_the_returned_day_is_a_date_only_value_at_midnight(): void
    {
        $today = $this->clock('Europe/Budapest')->today(CarbonImmutable::parse('2027-01-01 23:30:00', 'UTC'));

        $this->assertSame('2027-01-02 00:00:00', $today->format('Y-m-d H:i:s'));
    }

    public function test_the_period_bounds_are_the_local_day_boundaries_in_utc(): void
    {
        $clock = $this->clock('Europe/Budapest');
        $day = CarbonImmutable::parse('2027-07-01', 'UTC');

        $this->assertSame('2027-06-30 22:00:00', $clock->startOfDay($day)->format('Y-m-d H:i:s'));
        $this->assertSame('2027-07-01 22:00:00', $clock->startOfNextDay($day)->format('Y-m-d H:i:s'));

        $winter = CarbonImmutable::parse('2027-01-15', 'UTC');

        $this->assertSame('2027-01-14 23:00:00', $clock->startOfDay($winter)->format('Y-m-d H:i:s'));
    }

    public function test_a_utc_tenant_keeps_the_utc_day(): void
    {
        $this->assertSame('2027-01-01', $this->clock('UTC')->today(CarbonImmutable::parse('2027-01-01 23:30:00', 'UTC'))->toDateString());
    }

    private function clock(string $timezone): TenantClock
    {
        return new TenantClock(new class($timezone) implements TenantTimezone
        {
            public function __construct(private readonly string $timezone) {}

            public function current(): string
            {
                return $this->timezone;
            }

            public function forTenant(int $tenantId): string
            {
                return $this->timezone;
            }

            public function isValid(string $identifier): bool
            {
                return true;
            }
        });
    }
}
