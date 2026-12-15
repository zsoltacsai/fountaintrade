<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

use Carbon\CarbonImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class ReportPeriod
{
    private function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $timezone,
    ) {}

    public static function fromInput(?string $from, ?string $to, string $timezone): self
    {
        $toDate = $to === null
            ? CarbonImmutable::now($timezone)->startOfDay()
            : CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone);
        $fromDate = $from === null
            ? $toDate->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone);

        if ($fromDate->greaterThan($toDate)) {
            throw new InvalidArgumentException('The report period start is after its end.');
        }

        if ((int) $fromDate->diffInDays($toDate) > 366) {
            throw new InvalidArgumentException('The report period is longer than 366 days.');
        }

        return new self($fromDate, $toDate, $timezone);
    }

    public function startsAt(): CarbonImmutable
    {
        return $this->from->startOfDay();
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->to->addDay()->startOfDay();
    }

    /**
     * @return list<ReportSegment>
     */
    public function segments(): array
    {
        $startsAt = $this->startsAt();
        $endsAt = $this->endsAt();
        $transitions = (new DateTimeZone($this->timezone))->getTransitions($startsAt->getTimestamp(), $endsAt->getTimestamp() - 1);

        $segments = [];
        $segmentStart = $startsAt;
        $offset = (int) $transitions[0]['offset'];

        foreach (array_slice($transitions, 1) as $transition) {
            $at = CarbonImmutable::createFromTimestampUTC((int) $transition['ts']);

            if ($at <= $segmentStart || $at >= $endsAt) {
                continue;
            }

            $segments[] = new ReportSegment($segmentStart, $at, $offset);
            $segmentStart = $at;
            $offset = (int) $transition['offset'];
        }

        $segments[] = new ReportSegment($segmentStart, $endsAt, $offset);

        return $segments;
    }
}
