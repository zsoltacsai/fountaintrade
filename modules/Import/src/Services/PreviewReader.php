<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Reading\EncodingDetector;
use FountainTrade\Import\Support\ImportRunException;

final readonly class PreviewReader
{
    public function __construct(private SourceFiles $files) {}

    /**
     * @return array{encoding: string|null, delimiter: string|null, header_row: int, sheet: string|null, headers: list<string>, rows: list<list<string>>, columns: int, error: string|null}
     */
    public function read(ImportRun $run, ?string $encoding = null, ?string $delimiter = null, ?int $headerRow = null, ?string $sheet = null): array
    {
        $spreadsheet = $run->format !== 'csv';
        $encoding = $spreadsheet ? null : (in_array($encoding, EncodingDetector::SUPPORTED, true) ? $encoding : ($run->encoding ?? EncodingDetector::UTF8));
        $delimiter = $spreadsheet ? null : (in_array($delimiter, [';', ',', "\t"], true) ? $delimiter : ($run->delimiter ?? ';'));
        $headerRow = $headerRow !== null && $headerRow >= 1 && $headerRow <= 20 ? $headerRow : $run->header_row;
        $sheet = $spreadsheet ? ($sheet ?? $run->sheet) : null;
        $result = ['encoding' => $encoding, 'delimiter' => $delimiter, 'header_row' => $headerRow, 'sheet' => $sheet, 'headers' => [], 'rows' => [], 'columns' => 0, 'error' => null];

        if (! $run->hasFile() || $run->source_path === null) {
            return $result;
        }

        if ($spreadsheet && $sheet !== null && ! array_any($run->sheets ?? [], static fn (array $candidate): bool => $candidate['name'] === $sheet)) {
            return [...$result, 'error' => 'sheet_unavailable'];
        }

        try {
            $file = $this->files->open($run, $sheet);
        } catch (ImportRunException $exception) {
            return [...$result, 'error' => $exception->codeName];
        }

        if ($file === null) {
            return [...$result, 'error' => 'storage_unavailable'];
        }

        $limit = (int) config('import.preview_rows', 20);

        try {
            foreach ($file->read($encoding ?? EncodingDetector::UTF8, $delimiter ?? ';') as $rowNumber => $row) {
                if ($rowNumber < $headerRow) {
                    continue;
                }

                if ($rowNumber === $headerRow) {
                    $result['headers'] = $row->cells;
                    $result['columns'] = count($row->cells);

                    continue;
                }

                $result['rows'][] = $row->cells;

                if (count($result['rows']) >= $limit) {
                    break;
                }
            }
        } catch (ImportRunException $exception) {
            $result['error'] = $exception->codeName;
        } finally {
            $file->close();
        }

        return $result;
    }
}
