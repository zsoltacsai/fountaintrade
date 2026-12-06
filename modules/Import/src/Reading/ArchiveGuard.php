<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

use FountainTrade\Import\Support\ImportRunException;
use ZipArchive;

final class ArchiveGuard
{
    private const int RATIO_FLOOR = 1048576;

    public static function assertSafe(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportRunException('file_unreadable');
        }

        try {
            self::inspect($zip);
        } finally {
            $zip->close();
        }
    }

    private static function inspect(ZipArchive $zip): void
    {
        $maxEntries = (int) config('import.archive.max_entries', 200);
        $maxEntry = (int) config('import.archive.max_entry_bytes', 64 * 1048576);
        $maxTotal = (int) config('import.archive.max_total_bytes', 200 * 1048576);
        $maxRatio = (int) config('import.archive.max_ratio', 100);

        if ($zip->numFiles > $maxEntries) {
            throw new ImportRunException('archive_unsafe');
        }

        $declared = 0;
        $names = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                throw new ImportRunException('file_unreadable');
            }

            $name = (string) $stat['name'];

            if (! self::safeName($name) || isset($names[strtolower($name)])) {
                throw new ImportRunException('archive_unsafe');
            }

            $names[strtolower($name)] = true;

            if ((int) $stat['encryption_method'] !== 0) {
                throw new ImportRunException('encrypted_file');
            }

            $size = (int) $stat['size'];
            $compressed = (int) $stat['comp_size'];
            $declared += $size;

            if ($size > $maxEntry || $declared > $maxTotal || ($size >= self::RATIO_FLOOR && $size > $compressed * $maxRatio)) {
                throw new ImportRunException('archive_unsafe');
            }
        }

        $actual = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            $stream = $stat === false ? false : $zip->getStream((string) $stat['name']);

            if ($stream === false) {
                if ($stat !== false && str_ends_with((string) $stat['name'], '/')) {
                    continue;
                }

                throw new ImportRunException('file_unreadable');
            }

            $entry = 0;

            while (! feof($stream)) {
                $chunk = fread($stream, 65536);

                if ($chunk === false) {
                    fclose($stream);

                    throw new ImportRunException('file_unreadable');
                }

                $entry += strlen($chunk);
                $actual += strlen($chunk);

                if ($entry > $maxEntry || $actual > $maxTotal) {
                    fclose($stream);

                    throw new ImportRunException('archive_unsafe');
                }
            }

            fclose($stream);
        }
    }

    private static function safeName(string $name): bool
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            return false;
        }

        return ! in_array('..', explode('/', $name), true);
    }
}
