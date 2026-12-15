<?php

declare(strict_types=1);

namespace App\Dashboard;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Pos\Contracts\SaleReportSource;
use FountainTrade\Pos\Contracts\SaleWindow;
use FountainTrade\Pos\Contracts\SaleWindowTotals;

final readonly class SalesDashboard
{
    private const int SPARKLINE_DAYS = 7;

    public function __construct(
        private SaleReportSource $sales,
        private TenantTimezone $timezones,
        private DashboardWidgets $widgets,
    ) {}

    /**
     * @return array{
     *     today: array{gross: Money, count: int, gross_change: float|null, count_change: float|null},
     *     week: array{gross: Money, gross_change: float|null},
     *     sparkline: list<array{date: string, gross: int}>,
     *     other_currencies: list<string>,
     *     generated_at: string,
     * }
     */
    public function summary(string $currency, ?CarbonImmutable $now = null): array
    {
        $this->widgets->authorize(DashboardWidget::Revenue);

        $timezone = $this->timezones->current();
        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $today = $now->startOfDay();
        $weekStart = $now->startOfWeek(CarbonInterface::MONDAY);

        $windows = [];

        for ($offset = self::SPARKLINE_DAYS - 1; $offset >= 0; $offset--) {
            $day = $today->subDays($offset);
            $windows[] = new SaleWindow($day, $day->addDay()->startOfDay());
        }

        $todayIndex = count($windows);
        $windows[] = new SaleWindow($today, $now->addSecond());
        $windows[] = new SaleWindow($today->subDay(), $now->subDay());
        $windows[] = new SaleWindow($weekStart, $now->addSecond());
        $windows[] = new SaleWindow($weekStart->subWeek(), $now->subWeek());

        $totals = $this->totals($windows, $currency);

        $sparkline = [];

        for ($index = 0; $index < self::SPARKLINE_DAYS; $index++) {
            $sparkline[] = ['date' => $windows[$index]->startsAt->toDateString(), 'gross' => $totals['gross'][$index] ?? 0];
        }

        $gross = static fn (int $offset): int => $totals['gross'][$todayIndex + $offset] ?? 0;
        $count = static fn (int $offset): int => $totals['count'][$todayIndex + $offset] ?? 0;

        return [
            'today' => [
                'gross' => Money::ofMinor($gross(0), $currency),
                'count' => $count(0),
                'gross_change' => $this->change($gross(0), $gross(1)),
                'count_change' => $this->change($count(0), $count(1)),
            ],
            'week' => [
                'gross' => Money::ofMinor($gross(2), $currency),
                'gross_change' => $this->change($gross(2), $gross(3)),
            ],
            'sparkline' => $sparkline,
            'other_currencies' => $totals['other_currencies'],
            'generated_at' => $now->toIso8601String(),
        ];
    }

    /**
     * @return array{
     *     granularity: string,
     *     currency: array{code: string, fraction_digits: int},
     *     current: list<array{start: string, gross: int, count: int}>,
     *     previous: list<array{start: string, gross: int, count: int}>,
     *     other_currencies: list<string>,
     * }
     */
    public function series(Granularity $granularity, string $currency, ?CarbonImmutable $now = null): array
    {
        $this->widgets->authorize(DashboardWidget::Revenue);

        $timezone = $this->timezones->current();
        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $buckets = $granularity->buckets();
        $currentStart = $granularity->shift($granularity->startOf($now), -($buckets - 1));
        $previousStart = $granularity->shift($currentStart, -$buckets);

        $starts = [];
        $windows = [];

        for ($step = 0; $step < $buckets * 2; $step++) {
            $start = $granularity->shift($previousStart, $step);
            $starts[] = $start->toDateString();
            $windows[] = new SaleWindow($start, $granularity->shift($previousStart, $step + 1));
        }

        $totals = $this->totals($windows, $currency);
        $bucketAt = static fn (int $step): array => [
            'start' => $starts[$step],
            'gross' => $totals['gross'][$step] ?? 0,
            'count' => $totals['count'][$step] ?? 0,
        ];

        return [
            'granularity' => $granularity->value,
            'currency' => [
                'code' => $currency,
                'fraction_digits' => Money::zero($currency)->currency->fractionDigits,
            ],
            'previous' => array_map($bucketAt, range(0, $buckets - 1)),
            'current' => array_map($bucketAt, range($buckets, $buckets * 2 - 1)),
            'other_currencies' => $totals['other_currencies'],
        ];
    }

    /**
     * @param  list<SaleWindow>  $windows
     * @return array{gross: array<int, int>, count: array<int, int>, other_currencies: list<string>}
     */
    private function totals(array $windows, string $currency): array
    {
        $gross = [];
        $count = [];
        $other = [];

        foreach ($this->sales->windowTotals($windows) as $row) {
            /** @var SaleWindowTotals $row */
            $count[$row->window] = ($count[$row->window] ?? 0) + $row->count;

            if ($row->currencyCode === $currency) {
                $gross[$row->window] = ($gross[$row->window] ?? 0) + $row->grossTotal;
            } else {
                $other[$row->currencyCode] = true;
            }
        }

        $codes = array_keys($other);
        sort($codes);

        return ['gross' => $gross, 'count' => $count, 'other_currencies' => $codes];
    }

    private function change(int $current, int $previous): ?float
    {
        if ($previous === 0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}
