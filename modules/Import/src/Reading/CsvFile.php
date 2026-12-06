<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

use FountainTrade\Import\Support\ImportRunException;
use Generator;

final class CsvFile implements TabularFile
{
    /**
     * @param  resource  $stream
     */
    private function __construct(private $stream) {}

    /**
     * @param  resource  $source
     */
    public static function copyOf($source): self
    {
        $temp = fopen('php://temp/maxmemory:2097152', 'w+b');

        if ($temp === false) {
            throw new ImportRunException('storage_unavailable', 500);
        }

        stream_copy_to_stream($source, $temp);
        rewind($temp);

        return new self($temp);
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    public function detectEncoding(): string
    {
        return EncodingDetector::detect($this->stream);
    }

    public function detectDelimiter(string $encoding): string
    {
        $convert = $this->open($encoding);
        $line = fgets($this->stream);
        $counts = [';' => 0, ',' => 0, "\t" => 0];
        $inQuotes = false;

        foreach (mb_str_split($line === false ? '' : $this->decode($line, $encoding, $convert)) as $character) {
            if ($character === '"') {
                $inQuotes = ! $inQuotes;
            } elseif (! $inQuotes && isset($counts[$character])) {
                $counts[$character]++;
            }
        }

        arsort($counts);
        $best = (string) array_key_first($counts);

        return $counts[$best] === 0 ? ';' : $best;
    }

    /**
     * @return Generator<int, SourceRow>
     */
    public function read(string $encoding, string $delimiter): Generator
    {
        foreach ($this->rows($encoding, $delimiter) as $rowNumber => $cells) {
            yield $rowNumber => new SourceRow($cells);
        }
    }

    /**
     * @return Generator<int, list<string>>
     */
    public function rows(string $encoding, string $delimiter): Generator
    {
        $convert = $this->open($encoding);
        $rowNumber = 0;

        while (($cells = fgetcsv($this->stream, 0, $delimiter, '"', '')) !== false) {
            $rowNumber++;

            if ($cells === [null]) {
                continue;
            }

            yield $rowNumber => array_map(fn (?string $cell): string => $this->decode($cell ?? '', $encoding, $convert), $cells);
        }
    }

    private function open(string $encoding): bool
    {
        rewind($this->stream);
        $bom = EncodingDetector::bomLength($this->stream);

        if ($bom > 0) {
            fread($this->stream, $bom);
        }

        if ($encoding === EncodingDetector::UTF16_LE || $encoding === EncodingDetector::UTF16_BE) {
            stream_filter_append($this->stream, 'convert.iconv.'.$encoding.'/UTF-8', STREAM_FILTER_READ);
        }

        return in_array($encoding, [EncodingDetector::WINDOWS_1250, EncodingDetector::ISO_8859_2], true);
    }

    private function decode(string $cell, string $encoding, bool $convert): string
    {
        if ($convert) {
            set_error_handler(static fn (): bool => true);

            try {
                $converted = iconv($encoding, 'UTF-8', $cell);
            } finally {
                restore_error_handler();
            }

            if ($converted === false) {
                throw new ImportRunException('encoding_unreadable');
            }

            return $converted;
        }

        if (! mb_check_encoding($cell, 'UTF-8')) {
            throw new ImportRunException('encoding_unreadable');
        }

        return $cell;
    }
}
