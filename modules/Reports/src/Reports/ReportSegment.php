<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

use Carbon\CarbonImmutable;

final readonly class ReportSegment
{
    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public int $utcOffsetSeconds,
    ) {}
}
