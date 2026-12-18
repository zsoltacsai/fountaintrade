<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Incoming;

use Carbon\CarbonImmutable;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncRefused;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncWindows;
use PHPUnit\Framework\TestCase;

final class IncomingSyncWindowsTest extends TestCase
{
    public function test_a_range_of_at_most_35_days_is_one_window(): void
    {
        $windows = IncomingSyncWindows::between(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-05'));

        $this->assertCount(1, $windows);
        $this->assertSame('2026-12-05', $windows[0][1]->toDateString());
    }

    public function test_a_longer_range_is_split_into_contiguous_windows_of_at_most_35_days(): void
    {
        $windows = IncomingSyncWindows::between(CarbonImmutable::parse('2026-09-19'), CarbonImmutable::parse('2026-12-18'));

        $this->assertCount(3, $windows);
        $this->assertSame(['2026-09-19', '2026-10-23'], [$windows[0][0]->toDateString(), $windows[0][1]->toDateString()]);
        $this->assertSame('2026-10-24', $windows[1][0]->toDateString());
        $this->assertSame('2026-12-18', $windows[2][1]->toDateString());

        foreach ($windows as $index => [$from, $to]) {
            $this->assertLessThanOrEqual(34, $from->diffInDays($to));

            if ($index > 0) {
                $this->assertSame($windows[$index - 1][1]->addDay()->toDateString(), $from->toDateString());
            }
        }
    }

    public function test_36_days_need_two_windows(): void
    {
        $this->assertCount(2, IncomingSyncWindows::between(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-06')));
    }

    public function test_a_reversed_or_oversized_range_is_refused(): void
    {
        foreach ([['2026-12-02', '2026-12-01'], ['2020-01-01', '2026-12-01']] as [$from, $to]) {
            try {
                IncomingSyncWindows::between(CarbonImmutable::parse($from), CarbonImmutable::parse($to));
                $this->fail('The range must be refused.');
            } catch (IncomingSyncRefused $refused) {
                $this->assertSame(IncomingSyncRefused::RANGE_INVALID, $refused->reason);
            }
        }
    }

    public function test_the_windows_cover_every_day_exactly_once_across_both_clock_changes(): void
    {
        $from = CarbonImmutable::parse('2026-03-01');
        $to = CarbonImmutable::parse('2026-11-05');
        $days = [];

        foreach (IncomingSyncWindows::between($from, $to) as [$start, $end]) {
            $this->assertLessThanOrEqual(34, $start->diffInDays($end));

            for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                $days[] = $day->toDateString();
            }
        }

        $this->assertSame(array_values(array_unique($days)), $days);
        $this->assertSame('2026-03-01', $days[0]);
        $this->assertSame('2026-11-05', $days[array_key_last($days)]);
        $this->assertSame((int) $from->diffInDays($to) + 1, count($days));
        $this->assertContains('2026-03-29', $days);
        $this->assertContains('2026-10-25', $days);
    }

    public function test_a_window_of_exactly_35_days_is_one_window_and_the_36th_day_starts_the_next(): void
    {
        $windows = IncomingSyncWindows::between(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-02-05'));

        $this->assertCount(2, $windows);
        $this->assertSame(['2026-01-01', '2026-02-04'], [$windows[0][0]->toDateString(), $windows[0][1]->toDateString()]);
        $this->assertSame(['2026-02-05', '2026-02-05'], [$windows[1][0]->toDateString(), $windows[1][1]->toDateString()]);
    }
}
