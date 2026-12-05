<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Reading\CsvFile;
use FountainTrade\Import\Reading\EncodingDetector;
use FountainTrade\Import\Support\ImportRunException;
use Illuminate\Filesystem\FilesystemManager;

final readonly class PreviewReader
{
    public function __construct(private FilesystemManager $storage) {}

    /**
     * @return array{encoding: string, delimiter: string, header_row: int, headers: list<string>, rows: list<list<string>>, columns: int, error: string|null}
     */
    public function read(ImportRun $run, ?string $encoding = null, ?string $delimiter = null, ?int $headerRow = null): array
    {
        $encoding = in_array($encoding, EncodingDetector::SUPPORTED, true) ? $encoding : ($run->encoding ?? EncodingDetector::UTF8);
        $delimiter = in_array($delimiter, [';', ',', "\t"], true) ? $delimiter : ($run->delimiter ?? ';');
        $headerRow = $headerRow !== null && $headerRow >= 1 && $headerRow <= 20 ? $headerRow : $run->header_row;
        $result = ['encoding' => $encoding, 'delimiter' => $delimiter, 'header_row' => $headerRow, 'headers' => [], 'rows' => [], 'columns' => 0, 'error' => null];

        if (! $run->hasFile() || $run->source_path === null) {
            return $result;
        }

        $stream = $this->storage->disk((string) config('import.disk', 's3'))->readStream($run->source_path);

        if (! is_resource($stream)) {
            return [...$result, 'error' => 'storage_unavailable'];
        }

        $file = CsvFile::copyOf($stream);
        fclose($stream);
        $limit = (int) config('import.preview_rows', 20);

        try {
            foreach ($file->rows($encoding, $delimiter) as $rowNumber => $cells) {
                if ($rowNumber < $headerRow) {
                    continue;
                }

                if ($rowNumber === $headerRow) {
                    $result['headers'] = $cells;
                    $result['columns'] = count($cells);

                    continue;
                }

                $result['rows'][] = $cells;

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
