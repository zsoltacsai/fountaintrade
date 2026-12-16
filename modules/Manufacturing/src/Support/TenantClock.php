<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;

final readonly class TenantClock
{
    public function __construct(private TenantTimezone $timezones) {}

    public function today(?CarbonImmutable $now = null): CarbonImmutable
    {
        $instant = $now ?? CarbonImmutable::now();

        return CarbonImmutable::parse($instant->setTimezone($this->timezones->current())->toDateString(), 'UTC');
    }

    public function startOfDay(CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->toDateString().' 00:00:00', $this->timezones->current())->utc();
    }

    public function startOfNextDay(CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->addDay()->toDateString().' 00:00:00', $this->timezones->current())->utc();
    }
}
