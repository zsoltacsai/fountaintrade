<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Http\ProductionErrors;
use FountainTrade\Manufacturing\Reports\ManufacturingReports;
use FountainTrade\Manufacturing\Reports\ReportTable;
use FountainTrade\Manufacturing\Support\CsvCell;
use FountainTrade\Manufacturing\Support\TenantClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final readonly class ReportController
{
    public const string KEYS = 'log|yield|consumption|open-orders|cost|trace';

    public function __construct(private ManufacturingReports $reports, private TenantClock $clock) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize(ManufacturingReports::PERMISSION);

        $payload = ['reports' => ['log', 'yield', 'consumption', 'open-orders', 'cost', 'trace']];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('manufacturing/Reports', $payload + ['report' => null, 'columns' => [], 'rows' => [], 'truncated' => false, 'from' => null, 'to' => null, 'lot' => null, 'direction' => 'forward']);
    }

    public function show(Request $request, string $report): InertiaResponse|JsonResponse
    {
        [$from, $to, $table] = $this->build($request, $report);
        $payload = [
            'reports' => ['log', 'yield', 'consumption', 'open-orders', 'cost', 'trace'],
            'report' => $report,
            'columns' => $table->columns,
            'rows' => $table->rows,
            'truncated' => $table->truncated,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'lot' => $request->query('lot'),
            'direction' => $request->query('direction') === 'backward' ? 'backward' : 'forward',
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('manufacturing/Reports', $payload);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        [, , $table] = $this->build($request, $report);

        return response()->streamDownload(function () use ($table): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            fwrite($handle, CsvCell::BYTE_ORDER_MARK);
            fputcsv($handle, $table->columns, ';', '"', '');

            foreach (array_chunk($table->rows, 500) as $chunk) {
                foreach ($chunk as $row) {
                    fputcsv($handle, array_map(static fn (string $column): string => CsvCell::neutralize(self::cell($row[$column] ?? null)), $table->columns), ';', '"', '');
                }

                flush();
            }

            fclose($handle);
        }, 'manufacturing-'.$report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: ReportTable}
     */
    private function build(Request $request, string $report): array
    {
        Gate::authorize(ManufacturingReports::PERMISSION);

        try {
            $to = $this->date($request->query('to'), $this->clock->today());
            $from = $this->date($request->query('from'), $to->subDays(29));

            $table = match ($report) {
                'log' => $this->reports->log($from, $to),
                'yield' => $this->reports->yield($from, $to),
                'consumption' => $this->reports->consumption($from, $to),
                'open-orders' => $this->reports->openOrders(),
                'cost' => $this->reports->cost($from, $to),
                default => $this->reports->trace((string) $request->query('lot', ''), (string) $request->query('direction', 'forward')),
            };
        } catch (InvalidProduction $exception) {
            abort_if($exception->reason === 'feature_disabled', 404);

            throw ProductionErrors::toValidation($exception);
        }

        return [$from, $to, $table];
    }

    private function date(mixed $value, CarbonImmutable $default): CarbonImmutable
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw InvalidProduction::invalidPeriod();
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            throw InvalidProduction::invalidPeriod();
        }

        if ($date === null || $date->toDateString() !== $value) {
            throw InvalidProduction::invalidPeriod();
        }

        return $date;
    }

    private static function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }
}
