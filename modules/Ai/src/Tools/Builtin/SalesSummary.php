<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools\Builtin;

use Carbon\CarbonImmutable;
use DateTimeZone;
use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\InvalidToolInput;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Pos\Contracts\SaleReportSource;

final readonly class SalesSummary implements Tool
{
    private const int MAX_DAYS = 92;

    public function __construct(
        private SaleReportSource $sales,
        private TenantTimezone $timezone,
    ) {}

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'sales_summary',
            description: 'Totals of completed sales per day and currency for a date range (inclusive, at most 92 days, in the company time zone, dates as YYYY-MM-DD). Amounts are in minor currency units.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'from' => ['type' => 'string', 'format' => 'date', 'minLength' => 10, 'maxLength' => 10],
                    'to' => ['type' => 'string', 'format' => 'date', 'minLength' => 10, 'maxLength' => 10],
                ],
                'required' => ['from', 'to'],
                'additionalProperties' => false,
            ],
            permissions: ['reports.view'],
            module: 'reports',
            flag: ToolRunner::FLAG,
            risk: ToolRisk::Read,
            category: DataCategory::Sales,
            outputFields: ['date', 'currency', 'sales_count', 'net_total_minor', 'vat_total_minor', 'gross_total_minor', 'from', 'to', 'days'],
            maxRows: 400,
        );
    }

    public function execute(array $input): ToolOutput
    {
        $zone = $this->timezone->current();
        $from = (string) $input['from'];
        $to = (string) $input['to'];
        $days = (int) round(CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC')->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $to, 'UTC'), false)) + 1;

        if ($days < 1 || $days > self::MAX_DAYS) {
            throw InvalidToolInput::fields(['to']);
        }

        $startsAt = CarbonImmutable::createFromFormat('!Y-m-d', $from, $zone);
        $endsAt = CarbonImmutable::createFromFormat('!Y-m-d', $to, $zone)->addDay()->startOfDay();
        $rows = [];

        foreach ($this->segments($startsAt, $endsAt, $zone) as [$segmentStart, $segmentEnd, $offset]) {
            foreach ($this->sales->dailyTotals($segmentStart, $segmentEnd, $offset) as $day) {
                $key = $day->date.'|'.$day->currencyCode;
                $total = $rows[$key] ?? ['date' => $day->date, 'currency' => $day->currencyCode, 'sales_count' => 0, 'net_total_minor' => 0, 'vat_total_minor' => 0, 'gross_total_minor' => 0];
                $rows[$key] = [
                    ...$total,
                    'sales_count' => $total['sales_count'] + $day->count,
                    'net_total_minor' => $total['net_total_minor'] + $day->netTotal,
                    'vat_total_minor' => $total['vat_total_minor'] + $day->vatTotal,
                    'gross_total_minor' => $total['gross_total_minor'] + $day->grossTotal,
                ];
            }
        }

        ksort($rows);

        return new ToolOutput(array_values($rows), ['from' => $from, 'to' => $to, 'days' => $days]);
    }

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: int}>
     */
    private function segments(CarbonImmutable $startsAt, CarbonImmutable $endsAt, string $zone): array
    {
        $transitions = (new DateTimeZone($zone))->getTransitions($startsAt->getTimestamp(), $endsAt->getTimestamp() - 1);
        $segments = [];
        $segmentStart = $startsAt;
        $offset = (int) $transitions[0]['offset'];

        foreach (array_slice($transitions, 1) as $transition) {
            $at = CarbonImmutable::createFromTimestampUTC((int) $transition['ts']);

            if ($at <= $segmentStart || $at >= $endsAt) {
                continue;
            }

            $segments[] = [$segmentStart, $at, $offset];
            $segmentStart = $at;
            $offset = (int) $transition['offset'];
        }

        $segments[] = [$segmentStart, $endsAt, $offset];

        return $segments;
    }
}
