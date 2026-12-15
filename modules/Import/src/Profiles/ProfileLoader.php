<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

use FountainTrade\Core\Contracts\Import\ImportOption;
use FountainTrade\Import\Parsing\HeaderNormalizer;

final class ProfileLoader
{
    private const array FORMATS = ['csv', 'xlsx', 'xls'];

    public function load(string $json, string $source): ImportProfile
    {
        $data = json_decode($json, true, 32);

        if (! is_array($data)) {
            throw new InvalidProfile($source.': the profile is not valid JSON.');
        }

        $this->keys($data, ['key', 'program', 'version', 'formats', 'columns', 'targets'], ['row_rules', 'options'], $source);

        $key = $this->name($data['key'], $source.'.key');
        $columns = $this->columns($data['columns'], $source.'.columns');
        $options = $this->options($data['options'] ?? [], $source.'.options');
        $optionKeys = array_map(static fn (ImportOption $option): string => $option->key, $options);

        $profile = new ImportProfile(
            key: $key,
            program: $this->name($data['program'], $source.'.program'),
            version: $this->positive($data['version'], $source.'.version', 65535),
            formats: $this->formats($data['formats'], $source.'.formats'),
            columns: $columns,
            rowRules: $this->rowRules($data['row_rules'] ?? [], array_keys($columns), $optionKeys, $source.'.row_rules'),
            options: $options,
            targets: $this->targets($data['targets'], array_keys($columns), $options, $source.'.targets'),
        );

        if ($profile->targets === []) {
            throw new InvalidProfile($source.'.targets: at least one target is required.');
        }

        foreach ($columns as $column) {
            if ($column->required) {
                return $profile;
            }
        }

        throw new InvalidProfile($source.'.columns: at least one required column is needed for the fingerprint.');
    }

    /**
     * @return array<string, ProfileColumn>
     */
    private function columns(mixed $value, string $path): array
    {
        $columns = [];

        foreach ($this->map($value, $path) as $id => $definition) {
            $id = $this->name($id, $path);
            $definition = $this->map($definition, $path.'.'.$id);
            $this->keys($definition, ['headers'], ['required'], $path.'.'.$id);

            $headers = [];

            foreach ($this->list($definition['headers'], $path.'.'.$id.'.headers') as $header) {
                if (! is_string($header) || HeaderNormalizer::normalize($header) === '') {
                    throw new InvalidProfile($path.'.'.$id.'.headers: every header must be a non-empty text.');
                }

                $headers[] = HeaderNormalizer::normalize($header);
            }

            if ($headers === []) {
                throw new InvalidProfile($path.'.'.$id.'.headers: at least one header is required.');
            }

            $required = $definition['required'] ?? false;

            if (! is_bool($required)) {
                throw new InvalidProfile($path.'.'.$id.'.required: must be a boolean.');
            }

            $columns[$id] = new ProfileColumn($id, $headers, $required);
        }

        if ($columns === []) {
            throw new InvalidProfile($path.': at least one column is required.');
        }

        return $columns;
    }

    /**
     * @return list<ImportOption>
     */
    private function options(mixed $value, string $path): array
    {
        $options = [];

        foreach ($this->list($value, $path) as $index => $definition) {
            $definition = $this->map($definition, $path.'.'.$index);
            $this->keys($definition, ['key', 'values', 'default'], [], $path.'.'.$index);

            $key = $this->name($definition['key'], $path.'.'.$index.'.key');
            $values = array_map(fn (mixed $item): string => $this->name($item, $path.'.'.$index.'.values'), $this->list($definition['values'], $path.'.'.$index.'.values'));
            $default = $this->name($definition['default'], $path.'.'.$index.'.default');

            if (count($values) !== count(array_unique($values))) {
                throw new InvalidProfile($path.'.'.$index.'.values: duplicate values.');
            }

            if (array_any($options, static fn (ImportOption $existing): bool => $existing->key === $key)) {
                throw new InvalidProfile($path.'.'.$index.'.key: duplicate option key.');
            }

            if (! in_array($default, $values, true)) {
                throw new InvalidProfile($path.'.'.$index.'.default: must be one of the values.');
            }

            $options[] = new ImportOption(
                $key,
                'import::profiles.options.'.$key.'.label',
                $values,
                $default,
                'import::profiles.options.'.$key.'.help',
                array_combine($values, array_map(static fn (string $item): string => 'import::profiles.options.'.$key.'.'.$item, $values)),
            );
        }

        return $options;
    }

    /**
     * @param  list<string>  $columnIds
     * @param  list<string>  $optionKeys
     * @return list<ProfileRowRule>
     */
    private function rowRules(mixed $value, array $columnIds, array $optionKeys, string $path): array
    {
        $rules = [];

        foreach ($this->list($value, $path) as $index => $definition) {
            $at = $path.'.'.$index;
            $definition = $this->map($definition, $at);
            $this->keys($definition, ['reason', 'when'], ['action', 'code', 'field', 'option'], $at);

            $action = $definition['action'] ?? ProfileRowRule::SKIP;

            if (! in_array($action, [ProfileRowRule::SKIP, ProfileRowRule::FAIL], true)) {
                throw new InvalidProfile($at.'.action: must be skip or fail.');
            }

            $code = null;
            $field = null;

            if ($action === ProfileRowRule::FAIL) {
                $code = $this->name($definition['code'] ?? null, $at.'.code');
                $field = $this->name($definition['field'] ?? null, $at.'.field');
            } elseif (isset($definition['code']) || isset($definition['field'])) {
                throw new InvalidProfile($at.': a skip rule has no code or field.');
            }

            $option = null;

            if (isset($definition['option'])) {
                $raw = $this->map($definition['option'], $at.'.option');
                $this->keys($raw, ['key', 'value'], [], $at.'.option');
                $optionKey = $this->name($raw['key'], $at.'.option.key');

                if (! in_array($optionKey, $optionKeys, true)) {
                    throw new InvalidProfile($at.'.option.key: unknown profile option.');
                }

                $option = ['key' => $optionKey, 'value' => $this->name($raw['value'], $at.'.option.value')];
            }

            $conditions = [];

            foreach ($this->list($definition['when'], $at.'.when') as $position => $condition) {
                $conditions[] = $this->condition($condition, $columnIds, $at.'.when.'.$position);
            }

            if ($conditions === []) {
                throw new InvalidProfile($at.'.when: at least one condition is required.');
            }

            $rules[] = new ProfileRowRule($this->name($definition['reason'], $at.'.reason'), $action, $conditions, $option, $code, $field);
        }

        return $rules;
    }

    /**
     * @param  list<string>  $columnIds
     */
    private function condition(mixed $value, array $columnIds, string $path): ProfileCondition
    {
        $definition = $this->map($value, $path);
        $this->keys($definition, ['column', 'op'], ['value'], $path);

        $column = $this->name($definition['column'], $path.'.column');
        $operator = $definition['op'];

        if (! in_array($column, $columnIds, true)) {
            throw new InvalidProfile($path.'.column: unknown column.');
        }

        if (! is_string($operator) || ! in_array($operator, ProfileCondition::OPERATORS, true)) {
            throw new InvalidProfile($path.'.op: unknown operator.');
        }

        $argument = $definition['value'] ?? null;

        if (in_array($operator, ['matches', 'equals_column'], true) && ! is_string($argument)) {
            throw new InvalidProfile($path.'.value: a text is required.');
        }

        if ($operator === 'equals_column' && ! in_array($argument, $columnIds, true)) {
            throw new InvalidProfile($path.'.value: unknown column.');
        }

        if ($operator === 'matches') {
            set_error_handler(static fn (): bool => true, E_WARNING);
            try {
                if (preg_match(ProfileCondition::delimited((string) $argument), '') === false) {
                    throw new InvalidProfile($path.'.value: invalid pattern.');
                }
            } finally {
                restore_error_handler();
            }
        }

        if (in_array($operator, ['in', 'not_in'], true)) {
            $argument = array_map(fn (mixed $item): string => $this->text($item, $path.'.value'), $this->list($argument, $path.'.value'));
        } elseif (in_array($operator, ['empty', 'not_empty', 'zero_or_empty'], true) && $argument !== null) {
            throw new InvalidProfile($path.'.value: this operator takes no value.');
        }

        return new ProfileCondition($column, $operator, $argument);
    }

    /**
     * @param  list<string>  $columnIds
     * @param  list<ImportOption>  $profileOptions
     * @return array<string, ProfileTarget>
     */
    private function targets(mixed $value, array $columnIds, array $profileOptions, string $path): array
    {
        $targets = [];
        $optionKeys = array_map(static fn (ImportOption $option): string => $option->key, $profileOptions);

        foreach ($this->map($value, $path) as $key => $definition) {
            $key = $this->name($key, $path);
            $at = $path.'.'.$key;
            $definition = $this->map($definition, $at);
            $this->keys($definition, ['columns'], ['options', 'row_rules', 'record_rules', 'leading_zero_lengths'], $at);

            $columns = [];

            foreach ($this->map($definition['columns'], $at.'.columns') as $field => $columnId) {
                $field = $this->name($field, $at.'.columns');

                if (! is_string($columnId) || ! in_array($columnId, $columnIds, true)) {
                    throw new InvalidProfile($at.'.columns.'.$field.': unknown column.');
                }

                $columns[$field] = $columnId;
            }

            if ($columns === []) {
                throw new InvalidProfile($at.'.columns: at least one field is required.');
            }

            if (count($columns) !== count(array_unique($columns))) {
                throw new InvalidProfile($at.'.columns: a column can feed only one field.');
            }

            $options = [];

            foreach ($this->map($definition['options'] ?? [], $at.'.options') as $option => $optionValue) {
                $name = $this->name($option, $at.'.options');
                $chosen = $this->name($optionValue, $at.'.options.'.$name);
                $declared = array_find($profileOptions, static fn (ImportOption $candidate): bool => $candidate->key === $name);

                if ($declared !== null && ! in_array($chosen, $declared->values, true)) {
                    throw new InvalidProfile($at.'.options.'.$name.': must be one of the declared values.');
                }

                $options[$name] = $chosen;
            }

            $targets[$key] = new ProfileTarget(
                $key,
                $columns,
                $options,
                $this->rowRules($definition['row_rules'] ?? [], $columnIds, $optionKeys, $at.'.row_rules'),
                $this->recordRules($definition['record_rules'] ?? [], array_keys($columns), $at.'.record_rules'),
                $this->leadingZeroLengths($definition['leading_zero_lengths'] ?? [], array_keys($columns), $at.'.leading_zero_lengths'),
            );
        }

        return $targets;
    }

    /**
     * @param  list<string>  $fields
     * @return list<ProfileRecordRule>
     */
    private function recordRules(mixed $value, array $fields, string $path): array
    {
        $rules = [];

        foreach ($this->list($value, $path) as $index => $definition) {
            $at = $path.'.'.$index;
            $definition = $this->map($definition, $at);

            if (! isset($definition['type']) || ! is_string($definition['type']) || ! in_array($definition['type'], ProfileRecordRule::TYPES, true)) {
                throw new InvalidProfile($at.'.type: unknown rule type.');
            }

            $type = $definition['type'];
            unset($definition['type']);

            $parameters = match ($type) {
                ProfileRecordRule::DROP_SHORT_DIGITS => $this->dropShortDigits($definition, $fields, $at),
                ProfileRecordRule::SKIP_WHEN_ZERO => $this->skipWhenZero($definition, $fields, $at),
                default => $this->deriveVatRate($definition, $fields, $at),
            };

            $rules[] = new ProfileRecordRule($type, $parameters);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function dropShortDigits(array $definition, array $fields, string $path): array
    {
        $this->keys($definition, ['field', 'min_digits', 'code'], [], $path);

        return [
            'field' => $this->field($definition['field'], $fields, $path.'.field'),
            'min_digits' => $this->positive($definition['min_digits'], $path.'.min_digits'),
            'code' => $this->name($definition['code'], $path.'.code'),
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function skipWhenZero(array $definition, array $fields, string $path): array
    {
        $this->keys($definition, ['field', 'reason'], [], $path);

        return [
            'field' => $this->field($definition['field'], $fields, $path.'.field'),
            'reason' => $this->name($definition['reason'], $path.'.reason'),
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function deriveVatRate(array $definition, array $fields, string $path): array
    {
        $this->keys($definition, ['field', 'net', 'gross', 'rates', 'tolerance'], [], $path);

        $rates = [];

        foreach ($this->list($definition['rates'], $path.'.rates') as $rate) {
            $text = $this->text($rate, $path.'.rates');

            if (preg_match('/^\d{1,3}$/', $text) !== 1) {
                throw new InvalidProfile($path.'.rates: whole percentages are required.');
            }

            $rates[] = $text;
        }

        if ($rates === []) {
            throw new InvalidProfile($path.'.rates: at least one rate is required.');
        }

        $tolerance = $this->text($definition['tolerance'], $path.'.tolerance');

        if (preg_match('/^\d{1,3}(\.\d{1,4})?$/', $tolerance) !== 1) {
            throw new InvalidProfile($path.'.tolerance: a decimal number is required.');
        }

        $target = $this->name($definition['field'], $path.'.field');

        if (in_array($target, $fields, true)) {
            throw new InvalidProfile($path.'.field: the derived field must not be mapped from a column.');
        }

        return [
            'field' => $target,
            'net' => $this->field($definition['net'], $fields, $path.'.net'),
            'gross' => $this->field($definition['gross'], $fields, $path.'.gross'),
            'rates' => $rates,
            'tolerance' => $tolerance,
        ];
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, list<int>>
     */
    private function leadingZeroLengths(mixed $value, array $fields, string $path): array
    {
        $lengths = [];

        foreach ($this->map($value, $path) as $field => $list) {
            $field = $this->field($field, $fields, $path);
            $lengths[$field] = array_map(fn (mixed $length): int => $this->positive($length, $path.'.'.$field), $this->list($list, $path.'.'.$field));
        }

        return $lengths;
    }

    /**
     * @param  list<string>  $fields
     */
    private function field(mixed $value, array $fields, string $path): string
    {
        $field = $this->name($value, $path);

        if (! in_array($field, $fields, true)) {
            throw new InvalidProfile($path.': the field is not mapped by this target.');
        }

        return $field;
    }

    /**
     * @return list<string>
     */
    private function formats(mixed $value, string $path): array
    {
        $formats = array_map(fn (mixed $item): string => $this->name($item, $path), $this->list($value, $path));

        if ($formats === [] || array_diff($formats, self::FORMATS) !== []) {
            throw new InvalidProfile($path.': only csv, xlsx and xls are allowed.');
        }

        return $formats;
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $required
     * @param  list<string>  $optional
     */
    private function keys(array $data, array $required, array $optional, string $path): void
    {
        foreach ($required as $key) {
            if (! array_key_exists($key, $data)) {
                throw new InvalidProfile($path.': the key '.$key.' is missing.');
            }
        }

        foreach (array_keys($data) as $key) {
            if (! in_array($key, [...$required, ...$optional], true)) {
                throw new InvalidProfile($path.': the key '.$key.' is not allowed.');
            }
        }
    }

    /**
     * @return array<mixed>
     */
    private function map(mixed $value, string $path): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidProfile($path.': an object is required.');
        }

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $path): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidProfile($path.': a list is required.');
        }

        return $value;
    }

    private function name(mixed $value, string $path): string
    {
        if (! is_string($value) || $value === '' || mb_strlen($value) > 64) {
            throw new InvalidProfile($path.': a short text is required.');
        }

        return $value;
    }

    private function text(mixed $value, string $path): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (! is_string($value) || $value === '' || mb_strlen($value) > 64) {
            throw new InvalidProfile($path.': a short text is required.');
        }

        return $value;
    }

    private function positive(mixed $value, string $path, int $max = 100000): int
    {
        if (! is_int($value) || $value < 1 || $value > $max) {
            throw new InvalidProfile($path.': a positive whole number is required.');
        }

        return $value;
    }
}
