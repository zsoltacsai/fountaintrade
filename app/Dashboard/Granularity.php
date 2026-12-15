<?php

declare(strict_types=1);

namespace App\Dashboard;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

enum Granularity: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    public function buckets(): int
    {
        return match ($this) {
            self::Day => 14,
            self::Week => 12,
            self::Month => 12,
        };
    }

    public function startOf(CarbonImmutable $instant): CarbonImmutable
    {
        return match ($this) {
            self::Day => $instant->startOfDay(),
            self::Week => $instant->startOfWeek(CarbonInterface::MONDAY),
            self::Month => $instant->startOfMonth(),
        };
    }

    public function shift(CarbonImmutable $start, int $steps): CarbonImmutable
    {
        return match ($this) {
            self::Day => $start->addDays($steps),
            self::Week => $start->addWeeks($steps),
            self::Month => $start->addMonthsNoOverflow($steps),
        };
    }
}
