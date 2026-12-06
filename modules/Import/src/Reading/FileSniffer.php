<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

final class FileSniffer
{
    public const string EMPTY = 'empty';

    public const string ZIP = 'zip';

    public const string OLE = 'ole';

    public const string BINARY = 'binary';

    public const string TEXT = 'text';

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
