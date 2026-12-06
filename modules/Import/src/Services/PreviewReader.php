<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Profiles\ProfileDetector;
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
        $sample = $this->sample($run, $encoding, $delimiter, $sheet);

        return $this->slice($sample, $headerRow !== null && $headerRow >= 1 && $headerRow <= 20 ? $headerRow : $run->header_row);
    }

    /**
     * @return array{encoding: string|null, delimiter: string|null, sheet: string|null, top: array<int, list<string>>, error: string|null}
     */
    public function sample(ImportRun $run, ?string $encoding = null, ?string $delimiter = null, ?string $sheet = null): array
    {
        $spreadsheet = $run->format !== 'csv';
        $encoding = $spreadsheet ? null : (in_array($encoding, EncodingDetector::SUPPORTED, true) ? $encoding : ($run->encoding ?? EncodingDetector::UTF8));
        $delimiter = $spreadsheet ? null : (in_array($delimiter, [';', ',', "\t"], true) ? $delimiter : ($run->delimiter ?? ';'));
        $sheet = $spreadsheet ? ($sheet ?? $run->sheet) : null;
        $result = ['encoding' => $encoding, 'delimiter' => $delimiter, 'sheet' => $sheet, 'top' => [], 'error' => null];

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

        $limit = ProfileDetector::SEARCH_ROWS + (int) config('import.preview_rows', 20);

        try {
            foreach ($file->read($encoding ?? EncodingDetector::UTF8, $delimiter ?? ';') as $rowNumber => $row) {
                $result['top'][$rowNumber] = $row->cells;

                if (count($result['top']) >= $limit) {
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

    /**
     * @param  array{encoding: string|null, delimiter: string|null, sheet: string|null, top: array<int, list<string>>, error: string|null}  $sample
     * @return array{encoding: string|null, delimiter: string|null, header_row: int, sheet: string|null, headers: list<string>, rows: list<list<string>>, columns: int, error: string|null}
     */
    public function slice(array $sample, int $headerRow): array
    {
        $headers = $sample['top'][$headerRow] ?? [];
        $limit = (int) config('import.preview_rows', 20);
        $rows = [];

        foreach ($sample['top'] as $rowNumber => $cells) {
            if ($rowNumber > $headerRow && count($rows) < $limit) {
                $rows[] = $cells;
            }
        }

        return [
            'encoding' => $sample['encoding'],
            'delimiter' => $sample['delimiter'],
            'header_row' => $headerRow,
            'sheet' => $sample['sheet'],
            'headers' => $headers,
            'rows' => $rows,
            'columns' => count($headers),
            'error' => $sample['error'],
        ];
    }
}
