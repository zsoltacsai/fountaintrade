<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Reading\CsvFile;
use FountainTrade\Import\Support\CsvCell;
use FountainTrade\Import\Support\ImportPhase;
use FountainTrade\Import\Support\IssueMessages;
use Generator;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final readonly class ErrorReport
{
    public function __construct(private FilesystemManager $storage) {}

    public function stream(ImportRun $run, ImportTarget $target): StreamedResponse
    {
        return response()->streamDownload(function () use ($run, $target): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            $locale = $run->locale;
            $header = [
                (string) __('import::import.report.row', [], $locale),
                (string) __('import::import.report.field', [], $locale),
                (string) __('import::import.report.code', [], $locale),
                (string) __('import::import.report.message', [], $locale),
                (string) __('import::import.report.severity', [], $locale),
            ];

            fputcsv($out, $header, ';', '"', '');

            $file = $this->openSource($run);
            $source = $file?->rows($run->encoding ?? 'UTF-8', $run->delimiter ?? ';');
            $pending = null;

            try {
                foreach ($this->problems($run) as $row) {
                    $cells = $source === null ? [] : $this->cellsFor($source, $row->row_number, $run->header_row, $pending);
                    $issues = json_decode((string) $row->issues, true);

                    foreach (is_array($issues) ? $issues : [] as $issue) {
                        if (! is_array($issue)) {
                            continue;
                        }

                        $code = (string) ($issue['code'] ?? '');
                        $line = [
                            (string) $row->row_number,
                            (string) ($issue['field'] ?? ''),
                            $code,
                            IssueMessages::message($code, $target->module(), $locale),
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

    /**
     * @return LazyCollection<int, stdClass>
     */
    private function problems(ImportRun $run): LazyCollection
    {
        return DB::table('import_run_rows')
            ->where('run_id', $run->id)
            ->where('phase', ($run->phase ?? ImportPhase::Validate)->value)
            ->where(static function ($query): void {
                $query->where('outcome', 'failed')->orWhere('has_warning', true);
            })
            ->orderBy('row_number')
            ->select(['row_number', 'issues'])
            ->cursor();
    }

    private function openSource(ImportRun $run): ?CsvFile
    {
        if (! $run->hasFile() || $run->source_path === null) {
            return null;
        }

        try {
            $stream = $this->storage->disk((string) config('import.disk', 's3'))->readStream($run->source_path);

            if (! is_resource($stream)) {
                return null;
            }

            $file = CsvFile::copyOf($stream);
            fclose($stream);

            return $file;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  Generator<int, list<string>>  $source
     * @param  array{0: int, 1: list<string>}|null  $pending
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

            return $pending[0] === $rowNumber ? $pending[1] : [];
        }
    }
}
