<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Support;

final class PdfText
{
    public static function extract(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

        $text = [];

        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);

            if ($content === false || ! str_contains($content, 'TJ')) {
                continue;
            }

            preg_match_all('/\[((?:\\\\.|[^\]\\\\])*)\]\s*TJ/s', $content, $arrays);

            foreach ($arrays[1] as $array) {
                preg_match_all('/\(((?:\\\\.|[^()\\\\])*)\)|<([0-9A-Fa-f]+)>/s', $array, $strings, PREG_SET_ORDER);

                $text[] = implode('', array_map(static fn (array $part): string => self::decode(($part[2] ?? '') !== '' ? (string) hex2bin($part[2]) : self::unescape($part[1] ?? '')), $strings));
            }
        }

        return trim((string) preg_replace('/\s+/u', ' ', implode(' ', $text)));
    }

    public static function pageCount(string $pdf): int
    {
        return (int) preg_match_all('/\/Type \/Page\b(?!s)/', $pdf);
    }

    private static function unescape(string $literal): string
    {
        return (string) preg_replace_callback('/\\\\([0-7]{1,3}|.)/s', static fn (array $match): string => match (true) {
            ctype_digit($match[1]) => chr(octdec($match[1]) & 0xFF),
            $match[1] === 'n' => "\n",
            $match[1] === 'r' => "\r",
            $match[1] === 't' => "\t",
            $match[1] === 'b' => "\x08",
            $match[1] === 'f' => "\x0C",
            default => $match[1],
        }, $literal);
    }

    private static function decode(string $bytes): string
    {
        if (strlen($bytes) % 2 === 1) {
            $bytes .= "\0";
        }

        return mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
    }
}
