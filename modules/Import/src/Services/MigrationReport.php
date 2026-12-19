<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Import\Support\CsvCell;
use FountainTrade\Import\Support\TargetLabel;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class MigrationReport
{
    private const int WIDTH = 19;

    /**
     * @param  list<MigrationStep>  $steps
     */
    public function stream(array $steps): StreamedResponse
    {
        return response()->streamDownload(function () use ($steps): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                (string) __('import::import.migration.report.step'),
                (string) __('import::import.migration.report.target'),
                (string) __('import::import.migration.report.state'),
                (string) __('import::import.migration.report.run'),
                (string) __('import::import.migration.report.status'),
                (string) __('import::import.migration.report.profile'),
                (string) __('import::import.migration.report.format'),
                (string) __('import::import.migration.report.finished'),
                (string) __('import::import.migration.report.total'),
                (string) __('import::import.migration.report.created'),
                (string) __('import::import.migration.report.updated'),
                (string) __('import::import.migration.report.unchanged'),
                (string) __('import::import.migration.report.skipped'),
                (string) __('import::import.migration.report.profile_skipped'),
                (string) __('import::import.migration.report.failed'),
                (string) __('import::import.migration.report.warning'),
                (string) __('import::import.migration.report.reverted'),
                (string) __('import::import.migration.report.revert_skipped'),
                (string) __('import::import.migration.report.file_hash'),
            ], ';', '"', '');

            foreach ($steps as $index => $step) {
                fputcsv($out, array_map(static fn (string $cell): string => CsvCell::neutralize($cell), $this->line($index + 1, $step)), ';', '"', '');
            }

            fclose($out);
        }, 'import-migration-report-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return list<string>
     */
    private function line(int $number, MigrationStep $step): array
    {
        $head = [
            (string) $number,
            TargetLabel::of($step->target),
            (string) __('import::import.migration.states.'.$step->state->value),
        ];

        $run = $step->lastRun;

        if ($run === null) {
            return [...$head, ...array_fill(0, self::WIDTH - count($head), '')];
        }

        return [
            ...$head,
            (string) $run->id,
            (string) __('import::import.status.'.$run->status->value),
            (string) $run->profile,
            $run->format,
            $run->finished_at?->toIso8601String() ?? '',
            (string) $run->rows_total,
            (string) $run->rows_created,
            (string) $run->rows_updated,
            (string) $run->rows_unchanged,
            (string) $run->rows_skipped,
            (string) $run->rows_profile_skipped,
            (string) $run->rows_failed,
            (string) $run->rows_warning,
            (string) $run->rows_reverted,
            (string) $run->rows_revert_skipped,
            $run->source_sha256,
        ];
    }
}
