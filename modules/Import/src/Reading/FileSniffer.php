<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

use ZipArchive;

final class FileSniffer
{
    public const string EMPTY = 'empty';

    public const string ZIP = 'zip';

    public const string OLE = 'ole';

    public const string BINARY = 'binary';

    public const string TEXT = 'text';

    public const string WORKBOOK_XLSX = 'xlsx';

    public const string WORKBOOK_XLS = 'xls';

    public const string WORKBOOK_MACRO = 'macro';

    public const string WORKBOOK_ENCRYPTED = 'encrypted';

    public const string WORKBOOK_OTHER = 'other';

    private const int SCAN_CHUNK = 262144;

    public static function workbook(string $path): string
    {
        return match (self::sniff($path)) {
            self::ZIP => self::zipWorkbook($path),
            self::OLE => self::oleWorkbook($path),
            default => self::WORKBOOK_OTHER,
        };
    }

    private static function zipWorkbook(string $path): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return self::WORKBOOK_OTHER;
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
                return self::WORKBOOK_OTHER;
            }

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if ($stat !== false && (int) $stat['encryption_method'] !== 0) {
                    return self::WORKBOOK_ENCRYPTED;
                }
            }

            if ($zip->locateName('xl/vbaProject.bin') !== false) {
                return self::WORKBOOK_MACRO;
            }

            $types = $zip->getFromName('[Content_Types].xml', 1048576);

            if (is_string($types) && stripos($types, 'macroEnabled') !== false) {
                return self::WORKBOOK_MACRO;
            }

            return self::WORKBOOK_XLSX;
        } finally {
            $zip->close();
        }
    }

    private static function oleWorkbook(string $path): string
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return self::WORKBOOK_OTHER;
        }

        $encrypted = self::utf16('EncryptedPackage');
        $workbook = self::utf16('Workbook');
        $book = self::utf16('Book');
        $foundWorkbook = false;
        $carry = '';

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, self::SCAN_CHUNK);

                if ($chunk === false || $chunk === '') {
                    break;
                }

                $window = $carry.$chunk;

                if (str_contains($window, $encrypted)) {
                    return self::WORKBOOK_ENCRYPTED;
                }

                $foundWorkbook = $foundWorkbook || str_contains($window, $workbook) || str_contains($window, $book);
                $carry = substr($window, -64);
            }
        } finally {
            fclose($handle);
        }

        return $foundWorkbook ? self::WORKBOOK_XLS : self::WORKBOOK_OTHER;
    }

    private static function utf16(string $text): string
    {
        return implode("\0", str_split($text))."\0";
    }

    public static function sniff(string $path): string
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return self::BINARY;
        }

        $head = (string) fread($handle, 8192);
        fclose($handle);

        if ($head === '') {
            return self::EMPTY;
        }

        if (str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06")) {
            return self::ZIP;
        }

        if (str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return self::OLE;
        }

        $utf16 = str_starts_with($head, "\xFF\xFE") || str_starts_with($head, "\xFE\xFF");

        if (! $utf16 && str_contains($head, "\0")) {
            return self::BINARY;
        }

        return self::TEXT;
    }
}
