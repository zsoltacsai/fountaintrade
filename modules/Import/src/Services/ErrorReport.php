<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportRunChange;
use FountainTrade\Import\Reading\SourceRow;
use FountainTrade\Import\Reading\TabularFile;
use FountainTrade\Import\Support\CsvCell;
use FountainTrade\Import\Support\IssueSentences;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final readonly class ErrorReport
{
    public function __construct(private SourceFiles $files) {}

    public function stream(ImportRun $run, ImportTarget $target): StreamedResponse
    {
        return response()->streamDownload(function () use ($run, $target): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            $locale = $run->locale;
            $labels = IssueSentences::fieldLabels($target->fields(), $locale);

            $file = $this->openSource($run);
            $source = $file?->read($run->encoding ?? 'UTF-8', $run->delimiter ?? ';');
            $pending = null;
            $originalHeader = $source === null ? [] : $this->cellsFor($source, $run->header_row, $run->header_row, $pending);

            fputcsv($out, array_map(static fn (string $cell): string => CsvCell::neutralize($cell), [
                (string) __('import::import.report.row', [], $locale),
                (string) __('import::import.report.field', [], $locale),
                (string) __('import::import.report.code', [], $locale),
                (string) __('import::import.report.message', [], $locale),
                (string) __('import::import.report.severity', [], $locale),
                ...$originalHeader,
            ]), ';', '"', '');

            try {
                foreach ($this->problems($run) as $row) {
                    $cells = $source === null ? [] : $this->cellsFor($source, $row->row_number, $run->header_row, $pending);
                    $issues = json_decode((string) $row->issues, true);

                    foreach (is_array($issues) ? $issues : [] as $issue) {
                        if (! is_array($issue)) {
                            continue;
                        }

                        $code = (string) ($issue['code'] ?? '');
                        $field = isset($issue['field']) && is_string($issue['field']) && $issue['field'] !== '' ? $issue['field'] : null;
                        $line = [
                            (string) $row->row_number,
                            $field === null ? '' : ($labels[$field] ?? $field),
                            $code,
                            IssueSentences::sentence($code, $target->module(), (int) $row->row_number, $field, $labels, $locale),
                            (string) ($issue['severity'] ?? 'error'),
                            ...$cells,
                        ];

                        fputcsv($out, array_map(static fn (string $cell): string => CsvCell::neutralize($cell), $line), ';', '"', '');
                    }
                }
            } finally {
                $file?->close();
                fclose($out);
            }
        }, 'import-'.$run->id.'-errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function streamRevert(ImportRun $run): StreamedResponse
    {
        return response()->streamDownload(function () use ($run): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            $locale = $run->locale;
            fputcsv($out, [
                (string) __('import::import.report.row', [], $locale),
                (string) __('import::import.report.code', [], $locale),
                (string) __('import::import.report.message', [], $locale),
            ], ';', '"', '');

            foreach (ImportRunChange::query()->where('run_id', $run->id)->where('revert_outcome', 'skipped')->orderBy('row_number')->cursor() as $change) {
                $code = (string) $change->revert_reason;

                fputcsv($out, [(string) $change->row_number, $code, (string) __('import::import.revert.reasons.'.$code, [], $locale)], ';', '"', '');
            }

            fclose($out);
        }, 'import-'.$run->id.'-revert-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return LazyCollection<int, stdClass>
     */
    private function problems(ImportRun $run): LazyCollection
    {
        return DB::table('import_run_rows')
            ->where('run_id', $run->id)
            ->where('phase', $run->ledgerPhase()->value)
            ->where(static function ($query): void {
                $query->where('outcome', 'failed')->orWhere('has_warning', true);
            })
            ->orderBy('row_number')
            ->select(['row_number', 'issues'])
            ->cursor();
    }

    private function openSource(ImportRun $run): ?TabularFile
    {
        try {
            return $this->files->open($run);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  Generator<int, SourceRow>  $source
     * @param  array{0: int, 1: SourceRow}|null  $pending
     * @return list<string>
     */
    private function cellsFor(Generator $source, int $rowNumber, int $headerRow, ?array &$pending): array
    {
        while (true) {
            if ($pending === null) {
                if (! $source->valid()) {
                    return [];
                }

                $pending = [(int) $source->key(), $source->current()];
                $source->next();
            }

            if ($pending[0] < $rowNumber) {
                $pending = null;

                continue;
            }

            return $pending[0] === $rowNumber ? $pending[1]->cells : [];
        }
    }
}
