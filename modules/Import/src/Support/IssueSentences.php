<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

use FountainTrade\Core\Contracts\Import\ImportField;
use Illuminate\Support\Facades\Lang;

final class IssueSentences
{
    private const array SPECIFIC = [
        'required_missing' => 'import::import.sentences.required_missing',
        'invalid_value' => 'import::import.sentences.invalid_value',
        'value_too_long' => 'import::import.sentences.value_too_long',
        'duplicate_key_in_file' => 'import::import.sentences.duplicate_key_in_file',
        'formula_like_value' => 'import::import.sentences.formula_like_value',
    ];

    /**
     * @param  list<ImportField>  $fields
     * @return array<string, string>
     */
    public static function fieldLabels(array $fields, ?string $locale = null): array
    {
        $labels = [];

        foreach ($fields as $field) {
            $labels[$field->key] = (string) __($field->labelKey, [], $locale);
        }

        return $labels;
    }

    /**
     * @param  array<string, string>  $fieldLabels
     */
    public static function sentence(string $code, string $module, int $row, ?string $field, array $fieldLabels, ?string $locale = null): string
    {
        $label = $field === null || $field === '' ? null : ($fieldLabels[$field] ?? $field);

        if ($label !== null && isset(self::SPECIFIC[$code]) && Lang::has(self::SPECIFIC[$code], $locale)) {
            return (string) __(self::SPECIFIC[$code], ['row' => $row, 'field' => $label], $locale);
        }

        $message = IssueMessages::message($code, $module, $locale);

        if ($label !== null) {
            return (string) __('import::import.wizard.problems.sentence', ['row' => $row, 'field' => $label, 'message' => $message], $locale);
        }

        return (string) __('import::import.wizard.problems.sentence_plain', ['row' => $row, 'message' => $message], $locale);
    }
}
