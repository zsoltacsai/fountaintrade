<?php

declare(strict_types=1);

namespace App\Dashboard;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Pos\Contracts\SaleReportSource;

final readonly class SalesDashboard
{
    private const int SPARKLINE_DAYS = 7;

    public function __construct(
        private SaleReportSource $sales,
        private TenantTimezone $timezones,
    ) {}

    /**
     * @return array{
     *     today: array{gross: Money, count: int, gross_change: float|null, count_change: float|null},
     *     week: array{gross: Money, gross_change: float|null},
     *     sparkline: list<array{date: string, gross: int}>,
     *     generated_at: string,
     * }
     */
    public function summary(string $currency, ?CarbonImmutable $now = null): array
    {
        $timezone = $this->timezones->current();
        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $today = $now->startOfDay();
        $weekStart = $now->startOfWeek(CarbonInterface::MONDAY);
        $previousWeekStart = $weekStart->subWeek();
        $earliest = $today->subDays(Granularity::Day->buckets() - 1);
        $from = $previousWeekStart < $earliest ? $previousWeekStart : $earliest;
        $sameTimeYesterday = $now->subDay();
        $sameTimePreviousWeek = $now->subWeek();

        $days = [];
        $todayGross = $todayCount = $yesterdayGross = $yesterdayCount = 0;
        $weekGross = $previousWeekGross = 0;

        foreach ($this->sales->completionsBetween($from, $now->addSecond()) as $sale) {
            $completedAt = $sale->completedAt->setTimezone($timezone);
            $day = $completedAt->toDateString();
            $days[$day] = ($days[$day] ?? 0) + $sale->grossTotal;

            if ($completedAt >= $today) {
                $todayGross += $sale->grossTotal;
                $todayCount++;
            } elseif ($completedAt >= $today->subDay() && $completedAt < $sameTimeYesterday) {
                $yesterdayGross += $sale->grossTotal;
                $yesterdayCount++;
            }

            if ($completedAt >= $weekStart) {
                $weekGross += $sale->grossTotal;
            } elseif ($completedAt >= $previousWeekStart && $completedAt < $sameTimePreviousWeek) {
                $previousWeekGross += $sale->grossTotal;
            }
        }

        $sparkline = [];

        for ($offset = self::SPARKLINE_DAYS - 1; $offset >= 0; $offset--) {
            $date = $today->subDays($offset)->toDateString();
            $sparkline[] = ['date' => $date, 'gross' => $days[$date] ?? 0];
        }

        return [
            'today' => [
                'gross' => Money::ofMinor($todayGross, $currency),
                'count' => $todayCount,
                'gross_change' => $this->change($todayGross, $yesterdayGross),
                'count_change' => $this->change($todayCount, $yesterdayCount),
            ],
            'week' => [
                'gross' => Money::ofMinor($weekGross, $currency),
                'gross_change' => $this->change($weekGross, $previousWeekGross),
            ],
            'sparkline' => $sparkline,
            'generated_at' => $now->toIso8601String(),
        ];
    }

    /**
     * @return array{
     *     granularity: string,
     *     currency: array{code: string, fraction_digits: int},
     *     current: list<array{start: string, gross: int, count: int}>,
     *     previous: list<array{start: string, gross: int, count: int}>,
     * }
     */
    public function series(Granularity $granularity, string $currency, ?CarbonImmutable $now = null): array
    {
        $timezone = $this->timezones->current();
        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $buckets = $granularity->buckets();
        $currentStart = $granularity->shift($granularity->startOf($now), -($buckets - 1));
        $previousStart = $granularity->shift($currentStart, -$buckets);

        $totals = [];

        foreach ($this->sales->completionsBetween($previousStart, $granularity->shift($granularity->startOf($now), 1)) as $sale) {
            $key = $granularity->startOf($sale->completedAt->setTimezone($timezone))->toDateString();
            $totals[$key] ??= [0, 0];
            $totals[$key][0] += $sale->grossTotal;
            $totals[$key][1]++;
        }

        return [
            'granularity' => $granularity->value,
            'currency' => [
                'code' => $currency,
                'fraction_digits' => Money::zero($currency)->currency->fractionDigits,
            ],
            'current' => $this->window($granularity, $currentStart, $buckets, $totals),
            'previous' => $this->window($granularity, $previousStart, $buckets, $totals),
        ];
    }

    /**
     * @param  array<string, array{0: int, 1: int}>  $totals
     * @return list<array{start: string, gross: int, count: int}>
     */
    private function window(Granularity $granularity, CarbonImmutable $start, int $buckets, array $totals): array
    {
        $window = [];

        for ($step = 0; $step < $buckets; $step++) {
            $bucketStart = $granularity->shift($start, $step)->toDateString();
            $window[] = [
                'start' => $bucketStart,
                'gross' => $totals[$bucketStart][0] ?? 0,
                'count' => $totals[$bucketStart][1] ?? 0,
            ];
        }

        return $window;
    }

    private function change(int $current, int $previous): ?float
    {
        if ($previous === 0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}
