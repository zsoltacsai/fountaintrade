<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class ReportPeriod
{
    private function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    public static function fromInput(?string $from, ?string $to): self
    {
        $toDate = $to === null ? CarbonImmutable::today() : CarbonImmutable::parse($to)->startOfDay();
        $fromDate = $from === null ? $toDate->startOfMonth() : CarbonImmutable::parse($from)->startOfDay();

        if ($fromDate->greaterThan($toDate)) {
            throw new InvalidArgumentException('The report period start is after its end.');
        }

        if ((int) $fromDate->diffInDays($toDate) > 366) {
            throw new InvalidArgumentException('The report period is longer than 366 days.');
        }

        return new self($fromDate, $toDate);
    }
}
