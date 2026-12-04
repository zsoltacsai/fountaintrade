<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class BudapestCalendarDay
{
    public static function of(DateTimeInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::parse(
            CarbonImmutable::instance($instant)->setTimezone('Europe/Budapest')->toDateString(),
            (string) config('app.timezone'),
        );
    }
}
