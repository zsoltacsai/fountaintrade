<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

final class EncodingDetector
{
    public const string UTF8 = 'UTF-8';

    public const string UTF16_LE = 'UTF-16LE';

    public const string UTF16_BE = 'UTF-16BE';

    public const string WINDOWS_1250 = 'Windows-1250';

    public const string ISO_8859_2 = 'ISO-8859-2';

    public const array SUPPORTED = [self::UTF8, self::UTF16_LE, self::UTF16_BE, self::WINDOWS_1250, self::ISO_8859_2];

    private const int CHUNK = 65536;

    /**
     * @param  resource  $stream
     */
    public static function detect($stream): string
    {
        rewind($stream);
        $head = (string) fread($stream, 4);

        if (str_starts_with($head, "\xEF\xBB\xBF")) {
            return self::UTF8;
        }

        if (str_starts_with($head, "\xFF\xFE")) {
            return self::UTF16_LE;
        }

        if (str_starts_with($head, "\xFE\xFF")) {
            return self::UTF16_BE;
        }

        rewind($stream);

        $validUtf8 = true;
        $sawHigh = false;
        $sawControlRange = false;
        $sawIsoOnly = false;
        $carry = '';

        while (! feof($stream)) {
            $chunk = fread($stream, self::CHUNK);

            if ($chunk === false || $chunk === '') {
                break;
            }

            if (preg_match('/[\x80-\xFF]/', $chunk) === 1) {
                $sawHigh = true;
                $sawControlRange = $sawControlRange || preg_match('/[\x80-\x9F]/', $chunk) === 1;
                $sawIsoOnly = $sawIsoOnly || preg_match('/[\xA1\xA6\xAC\xB1\xB6\xBC]/', $chunk) === 1;
            }

            if ($validUtf8) {
                $buffer = $carry.$chunk;
                $carry = self::incompleteTail($buffer);
                $complete = $carry === '' ? $buffer : substr($buffer, 0, -strlen($carry));
                $validUtf8 = mb_check_encoding($complete, 'UTF-8');
            }
        }

        if ($validUtf8 && $carry === '') {
            return self::UTF8;
        }

        if (! $sawHigh) {
            return self::UTF8;
        }

        return ! $sawControlRange && $sawIsoOnly ? self::ISO_8859_2 : self::WINDOWS_1250;
    }

    /**
     * @param  resource  $stream
     */
    public static function bomLength($stream): int
    {
        rewind($stream);
        $head = (string) fread($stream, 4);
        rewind($stream);

        return match (true) {
            str_starts_with($head, "\xEF\xBB\xBF") => 3,
            str_starts_with($head, "\xFF\xFE"), str_starts_with($head, "\xFE\xFF") => 2,
            default => 0,
        };
    }

    private static function incompleteTail(string $buffer): string
    {
        $length = strlen($buffer);

        for ($back = 1; $back <= min(3, $length); $back++) {
            $byte = ord($buffer[$length - $back]);

            if ($byte < 0x80) {
                return '';
            }

            if ($byte >= 0xC0) {
                $needed = $byte >= 0xF0 ? 4 : ($byte >= 0xE0 ? 3 : 2);

                return $back < $needed ? substr($buffer, -$back) : '';
            }
        }

        return '';
    }
}
