<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportSeverity;
use FountainTrade\Import\Parsing\ValueParser;

final readonly class RecordBuilder
{
    public function __construct(private ValueParser $parser) {}

    /**
     * @param  list<ImportField>  $fields
     * @param  array<string, int>  $mapping
     * @param  list<string>  $cells
     */
    public function build(int $rowNumber, array $fields, array $mapping, array $cells, bool $clearEmpty): BuiltRow
    {
        $values = [];
        $issues = [];
        $blank = true;
        $maxCell = (int) config('import.max_cell_length', 32767);

        foreach ($fields as $field) {
            if (! isset($mapping[$field->key])) {
                continue;
            }

            $raw = $cells[$mapping[$field->key]] ?? '';

            if (trim($raw) !== '') {
                $blank = false;
            }

            if (mb_strlen($raw) > $maxCell || ($field->maxLength !== null && mb_strlen(trim($raw)) > $field->maxLength)) {
                $issues[] = new ImportIssue('value_too_long', $field->key);

                continue;
            }

            $parsed = $this->parser->parse($field, $raw);

            if (! $parsed->valid) {
                $issues[] = new ImportIssue('invalid_value', $field->key);

                continue;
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

    private function isFormulaLike(ImportField $field, string $value): bool
    {
        return in_array($field->type, [ImportFieldType::Text, ImportFieldType::Email], true)
            && in_array($value[0], ['=', '@', "\t", "\r"], true);
    }
}
