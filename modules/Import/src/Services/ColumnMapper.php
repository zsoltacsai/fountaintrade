<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Import\Parsing\HeaderNormalizer;
use FountainTrade\Import\Support\ImportRunException;

final class ColumnMapper
{
    /**
     * @param  list<ImportField>  $fields
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    public function suggest(array $fields, array $headers): array
    {
        $normalizedHeaders = array_map(HeaderNormalizer::normalize(...), $headers);
        $mapping = [];
        $used = [];

        foreach ($fields as $field) {
            $names = array_map(HeaderNormalizer::normalize(...), [$field->key, ...$field->aliases]);

            foreach ($normalizedHeaders as $index => $header) {
                if ($header !== '' && ! isset($used[$index]) && in_array($header, $names, true)) {
                    $mapping[$field->key] = $index;
                    $used[$index] = true;

                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * @param  list<ImportField>  $fields
     * @param  array<string, mixed>  $mapping
     * @return array<string, int>
     */
    public function validate(array $fields, array $mapping, int $columnCount): array
    {
        $known = [];

        foreach ($fields as $field) {
            $known[$field->key] = $field;
        }

        $clean = [];
        $usedColumns = [];

        foreach ($mapping as $field => $column) {
            if ($column === null || $column === '') {
                continue;
            }

            if (! isset($known[$field])) {
                throw new ImportRunException('unknown_field');
            }

            if (! is_int($column) && ! (is_string($column) && ctype_digit($column))) {
                throw new ImportRunException('column_out_of_range');
            }

            $index = (int) $column;

            if ($index < 0 || $index >= $columnCount) {
                throw new ImportRunException('column_out_of_range');
            }

            if (isset($usedColumns[$index])) {
                throw new ImportRunException('duplicate_mapping');
            }

            $usedColumns[$index] = true;
            $clean[$field] = $index;
        }

        foreach ($fields as $field) {
            if ($field->required && ! isset($clean[$field->key])) {
                throw new ImportRunException('required_column_missing');
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, int>  $mapping
     * @param  array<string, string>  $options
     */
    public function hash(array $mapping, array $options, ?string $encoding, ?string $delimiter, int $headerRow, ?string $sheet = null, ?string $profile = null, ?int $profileVersion = null): string
    {
        ksort($mapping);
        ksort($options);

        $parts = [$mapping, $options, $encoding, $delimiter, $headerRow];

        if ($sheet !== null) {
            $parts[] = $sheet;
        }

        if ($profile !== null) {
            $parts[] = [$profile, $profileVersion];
        }

        return hash('sha256', (string) json_encode($parts, JSON_THROW_ON_ERROR));
    }
}
