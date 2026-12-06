<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use Carbon\CarbonImmutable;

final readonly class ClosingWindow
{
    public CarbonImmutable $startsAt;

    public CarbonImmutable $endsAt;

    public function __construct(
        public string $timezone,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        public bool $legacy = false,
    ) {
        $storage = (string) config('app.timezone');

        $this->startsAt = $startsAt->setTimezone($storage);
        $this->endsAt = $endsAt->setTimezone($storage);
    }

    public static function ofDays(string $timezone, string $fromDate, string $toDate): self
    {
        return new self($timezone, self::dayStart($fromDate, $timezone), self::dayStart(self::nextDate($toDate), $timezone));
    }

    public static function legacyDay(string $date): self
    {
        return new self('UTC', self::dayStart($date, 'UTC'), self::dayStart(self::nextDate($date), 'UTC'), true);
    }

    public function withStart(CarbonImmutable $startsAt): self
    {
        return new self($this->timezone, $startsAt, $this->endsAt, $this->legacy);
    }

    public function withEnd(CarbonImmutable $endsAt): self
    {
        return new self($this->timezone, $this->startsAt, $endsAt, $this->legacy);
    }

    public function overlaps(self $other): bool
    {
        return $this->startsAt < $other->endsAt && $other->startsAt < $this->endsAt;
    }

    public function isEmpty(): bool
    {
        return $this->startsAt >= $this->endsAt;
    }

    private static function dayStart(string $date, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
    }

    private static function nextDate(string $date): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC')->addDay()->toDateString();
    }
}
