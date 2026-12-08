<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use FountainTrade\Core\Contracts\Privacy\PersonalDataExportRenderer;

final readonly class JsonCsvPersonalDataExportRenderer implements PersonalDataExportRenderer
{
    public function json(array $exports): string
    {
        $document = [];

        foreach ($exports as $export) {
            $document[$export->source] = [
                'records' => $export->records,
                'note' => $export->note,
            ];
        }

        return json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function csv(array $exports): string
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return '';
        }

        fwrite($stream, "\u{FEFF}");

        $columns = ['source'];

        foreach ($exports as $export) {
            foreach ($export->records as $record) {
                foreach (array_keys($record) as $key) {
                    if (! in_array($key, $columns, true)) {
                        $columns[] = $key;
                    }
                }
            }
        }

        fputcsv($stream, $columns, ',', '"', '');

        foreach ($exports as $export) {
            foreach ($export->records as $record) {
                $row = ['source' => $export->source, ...$record];
                fputcsv($stream, array_map(fn (string $column): string => $this->cell($row[$column] ?? null), $columns), ',', '"', '');
            }
        }

        rewind($stream);
        $contents = (string) stream_get_contents($stream);
        fclose($stream);

        return $contents;
    }

    private function cell(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default => '',
        };

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }
}
