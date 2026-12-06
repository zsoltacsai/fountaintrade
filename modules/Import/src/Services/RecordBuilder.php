<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportSeverity;
use FountainTrade\Import\Parsing\ValueParser;
use FountainTrade\Import\Profiles\ProfileRuntime;
use FountainTrade\Import\Reading\SourceRow;

final readonly class RecordBuilder
{
    private const array LEADING_ZERO_LENGTHS = [11, 12, 13, 14];

    public function __construct(private ValueParser $parser) {}

    /**
     * @param  list<ImportField>  $fields
     * @param  array<string, int>  $mapping
     */
    public function build(int $rowNumber, array $fields, array $mapping, SourceRow $row, bool $clearEmpty, ?ProfileRuntime $profile = null): BuiltRow
    {
        $values = [];
        $issues = [];
        $blank = true;
        $maxCell = (int) config('import.max_cell_length', 32767);
        $numeric = array_flip($row->numeric);
        $formulas = array_flip($row->formulas);

        foreach ($fields as $field) {
            if (! isset($mapping[$field->key])) {
                continue;
            }

            $column = $mapping[$field->key];
            $raw = $row->cells[$column] ?? '';
            $isNumeric = isset($numeric[$column]);

            if (trim($raw) !== '') {
                $blank = false;
            }

            if (mb_strlen($raw) > $maxCell || ($field->maxLength !== null && mb_strlen(trim($raw)) > $field->maxLength)) {
                $issues[] = new ImportIssue('value_too_long', $field->key);

                continue;
            }

            $parsed = $this->parser->parse($field, $raw, $isNumeric, $row->date1904);

            if (! $parsed->valid) {
                $issues[] = new ImportIssue('invalid_value', $field->key);

                continue;
            }

            if (isset($formulas[$column]) && trim($raw) !== '') {
                $issues[] = new ImportIssue('formula_cell', $field->key, ImportSeverity::Warning);
            }

            if ($isNumeric && $field->type === ImportFieldType::Text && $this->mayHaveLostZeros(trim($raw), $profile?->leadingZeroLengths($field->key) ?? self::LEADING_ZERO_LENGTHS)) {
                $issues[] = new ImportIssue('possible_lost_leading_zeros', $field->key, ImportSeverity::Warning);
            }

            if ($parsed->value === null && ! $clearEmpty) {
                continue;
            }

            $values[$field->key] = $parsed->value;

            if (is_string($parsed->value) && $this->isFormulaLike($field, $parsed->value)) {
                $issues[] = new ImportIssue('formula_like_value', $field->key, ImportSeverity::Warning);
            }
        }

        return new BuiltRow(new ImportRecord($rowNumber, $values), $issues, $blank);
    }

    /**
     * @param  list<int>  $lengths
     */
    private function mayHaveLostZeros(string $value, array $lengths): bool
    {
        return ctype_digit($value) && in_array(strlen($value), $lengths, true);
    }

    private function isFormulaLike(ImportField $field, string $value): bool
    {
        return in_array($field->type, [ImportFieldType::Text, ImportFieldType::Email], true)
            && in_array($value[0], ['=', '@', "\t", "\r"], true);
    }
}
