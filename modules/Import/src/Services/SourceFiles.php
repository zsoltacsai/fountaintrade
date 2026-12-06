<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Reading\CsvFile;
use FountainTrade\Import\Reading\SpreadsheetFile;
use FountainTrade\Import\Reading\TabularFile;
use FountainTrade\Import\Support\ImportRunException;
use Illuminate\Filesystem\FilesystemManager;

final readonly class SourceFiles
{
    public function __construct(private FilesystemManager $storage) {}

    public function open(ImportRun $run, ?string $sheet = null): ?TabularFile
    {
        if (! $run->hasFile() || $run->source_path === null) {
            return null;
        }

        $stream = $this->storage->disk((string) config('import.disk', 's3'))->readStream($run->source_path);

        if (! is_resource($stream)) {
            return null;
        }

        try {
            if (in_array($run->format, [SpreadsheetFile::XLSX, SpreadsheetFile::XLS], true)) {
                $file = SpreadsheetFile::copyOf($stream, $run->format);

                try {
                    return $file->guard(self::verdictKey($run))->select($sheet ?? $run->sheet);
                } catch (ImportRunException $exception) {
                    $file->close();

                    throw $exception;
                }
            }

            return CsvFile::copyOf($stream);
        } finally {
            fclose($stream);
        }
    }

    public static function verdictKey(ImportRun $run): string
    {
        return 'import:archive-verdict:'.$run->id.':'.$run->source_sha256;
    }
}
