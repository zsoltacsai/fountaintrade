<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportSeverity;
use FountainTrade\Import\Reading\SourceRow;
use FountainTrade\Import\Services\BuiltRow;

final class ProfileRuntime
{
    private const string ZERO = '/^[+-]?(0+([.,]0*)?|[.,]0+)$/';

    /** @var array<string, int> */
    private array $skipped = [];

    /**
     * @param  array<string, int>  $columns
     * @param  list<ProfileRowRule>  $rowRules
     * @param  list<ProfileRecordRule>  $recordRules
     */
    private function __construct(
        private readonly ProfileTarget $target,
        private readonly array $columns,
        private readonly array $rowRules,
        private readonly array $recordRules,
    ) {}

    /**
     * @param  list<string>  $headers
     * @param  array<string, string>  $options
     */
    public static function make(ImportProfile $profile, string $targetKey, array $headers, array $options): self
    {
        $target = $profile->targets[$targetKey] ?? throw new InvalidProfile('The profile '.$profile->key.' has no '.$targetKey.' target.');
        $columns = $profile->resolveColumns($headers);
        $values = [...$profile->defaultOptions(), ...$options];

        $active = array_values(array_filter(
            [...$profile->rowRules, ...$target->rowRules],
            static fn (ProfileRowRule $rule): bool => ($rule->option === null || ($values[$rule->option['key']] ?? null) === $rule->option['value'])
                && array_all($rule->conditions, static fn (ProfileCondition $condition): bool => isset($columns[$condition->column])
                    && ($condition->operator !== 'equals_column' || isset($columns[self::operandOf($condition)]))),
        ));

        return new self($target, $columns, $active, $target->recordRules);
    }

    /**
     * @return array<string, int>
     */
    public function mapping(): array
    {
        $mapping = [];

        foreach ($this->target->columns as $field => $columnId) {
            if (isset($this->columns[$columnId])) {
                $mapping[$field] = $this->columns[$columnId];
            }
        }

        return $mapping;
    }

    /**
     * @return array<string, string>
     */
    public function targetOptions(): array
    {
        return $this->target->options;
    }

    /**
     * @return list<int>|null
     */
    public function leadingZeroLengths(string $field): ?array
    {
        return $this->target->leadingZeroLengths[$field] ?? null;
    }

    public function skips(SourceRow $row): bool
    {
        foreach ($this->rowRules as $rule) {
            if ($rule->action === ProfileRowRule::SKIP && $this->holds($rule, $row)) {
                $this->skipped[$rule->reason] = ($this->skipped[$rule->reason] ?? 0) + 1;

                return true;
            }
        }

        return false;
    }

    public function refine(BuiltRow $built, SourceRow $row): ?BuiltRow
    {
        $issues = $built->issues;

        foreach ($this->rowRules as $rule) {
            if ($rule->action === ProfileRowRule::FAIL && $rule->code !== null && $this->holds($rule, $row)) {
                $issues[] = new ImportIssue($rule->code, $rule->field);
            }
        }

        if (array_any($issues, static fn (ImportIssue $issue): bool => $issue->isError())) {
            return new BuiltRow($built->record, $issues, $built->blank);
        }

        $values = $built->record->values;

        foreach ($this->recordRules as $rule) {
            $parameters = $rule->parameters;

            switch ($rule->type) {
                case ProfileRecordRule::DROP_SHORT_DIGITS:
                    $field = (string) $parameters['field'];
                    $value = $values[$field] ?? null;

                    if ((is_string($value) || is_int($value)) && preg_match('/^\d+$/', (string) $value) === 1 && strlen((string) $value) < (int) $parameters['min_digits']) {
                        unset($values[$field]);
                        $issues[] = new ImportIssue((string) $parameters['code'], $field, ImportSeverity::Warning);
                    }

                    break;
                case ProfileRecordRule::SKIP_WHEN_ZERO:
                    $value = $values[(string) $parameters['field']] ?? null;

                    if ((is_string($value) || is_int($value)) && preg_match(self::ZERO, (string) $value) === 1) {
                        $reason = (string) $parameters['reason'];
                        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;

                        return null;
                    }

                    break;
                default:
                    $this->derive($parameters, $values, $issues);
            }
        }

        return new BuiltRow(new ImportRecord($built->record->rowNumber, $values), $issues, $built->blank);
    }

    /**
     * @return array<string, int>
     */
    public function skippedCounts(): array
    {
        return $this->skipped;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @param  array<string, scalar|null>  $values
     * @param  list<ImportIssue>  $issues
     */
    private function derive(array $parameters, array &$values, array &$issues): void
    {
        $field = (string) $parameters['field'];
        $net = $values[(string) $parameters['net']] ?? null;
        $gross = $values[(string) $parameters['gross']] ?? null;

        if (array_key_exists($field, $values) || ! is_string($net) || ! is_string($gross)) {
            return;
        }

        /** @var list<string> $rates */
        $rates = $parameters['rates'];
        $result = VatDerivation::from($net, $gross, $rates, (string) $parameters['tolerance']);

        if ($result->rate !== null) {
            $values[$field] = $result->rate;
        }

        if ($result->issue !== null) {
            $issues[] = new ImportIssue($result->issue, $result->error ? (string) $parameters['gross'] : $field, $result->error ? ImportSeverity::Error : ImportSeverity::Warning);
        }
    }

    private function holds(ProfileRowRule $rule, SourceRow $row): bool
    {
        foreach ($rule->conditions as $condition) {
            if (! $this->check($condition, $row)) {
                return false;
            }
        }

        return true;
    }

    private static function operandOf(ProfileCondition $condition): string
    {
        return is_string($condition->value) ? $condition->value : '';
    }

    private function check(ProfileCondition $condition, SourceRow $row): bool
    {
        $value = $this->cell($row, $condition->column);

        return match ($condition->operator) {
            'empty' => $value === '',
            'not_empty' => $value !== '',
            'matches' => preg_match(ProfileCondition::delimited(self::operandOf($condition)), $value) === 1,
            'equals_column' => $value !== '' && $value === $this->cell($row, self::operandOf($condition)),
            'zero_or_empty' => $value === '' || preg_match(self::ZERO, $value) === 1,
            'in' => in_array(mb_strtoupper($value), $this->upper($condition), true),
            default => ! in_array(mb_strtoupper($value), $this->upper($condition), true),
        };
    }

    /**
     * @return list<string>
     */
    private function upper(ProfileCondition $condition): array
    {
        return array_map(mb_strtoupper(...), is_array($condition->value) ? $condition->value : []);
    }

    private function cell(SourceRow $row, string $columnId): string
    {
        return trim(str_replace(["\u{00A0}", "\0", "\u{FEFF}"], ' ', $row->cells[$this->columns[$columnId] ?? -1] ?? ''));
    }
}
