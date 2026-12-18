<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use Carbon\CarbonImmutable;

final readonly class IncomingSyncWindows
{
    public const int MAX_WINDOW_DAYS = 35;

    public const int MAX_RANGE_DAYS = 1100;

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     *
     * @throws IncomingSyncRefused
     */
    public static function between(CarbonImmutable $from, CarbonImmutable $to, int $windowDays = self::MAX_WINDOW_DAYS): array
    {
        $from = $from->startOfDay();
        $to = $to->startOfDay();
        $windowDays = max(1, min(self::MAX_WINDOW_DAYS, $windowDays));

        if ($from->gt($to) || $from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            throw IncomingSyncRefused::because(IncomingSyncRefused::RANGE_INVALID);
        }

        $windows = [];
        $cursor = $from;

        while ($cursor->lte($to)) {
            $end = $cursor->addDays($windowDays - 1);
            $end = $end->gt($to) ? $to : $end;
            $windows[] = [$cursor, $end];
            $cursor = $end->addDay();
        }

        return $windows;
    }
}
