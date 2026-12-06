<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportOption;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Parsing\HeaderNormalizer;

final readonly class ImportProfile
{
    /**
     * @param  list<string>  $formats
     * @param  array<string, ProfileColumn>  $columns
     * @param  list<ProfileRowRule>  $rowRules
     * @param  list<ImportOption>  $options
     * @param  array<string, ProfileTarget>  $targets
     */
    public function __construct(
        public string $key,
        public string $program,
        public int $version,
        public array $formats,
        public array $columns,
        public array $rowRules,
        public array $options,
        public array $targets,
    ) {}

    public function supports(string $targetKey, string $format): bool
    {
        return isset($this->targets[$targetKey]) && in_array($format, $this->formats, true);
    }

    public function declaredBy(ImportTarget $target): bool
    {
        $mine = $this->targets[$target->key()] ?? null;

        if ($mine === null) {
            return false;
        }

        $fields = array_map(static fn (ImportField $field): string => $field->key, $target->fields());

        if (array_any(array_keys($mine->columns), static fn (string $field): bool => ! in_array($field, $fields, true))) {
            return false;
        }

        foreach ($mine->recordRules as $rule) {
            if ($rule->type === ProfileRecordRule::DERIVE_VAT_RATE && ! in_array((string) ($rule->parameters['field'] ?? ''), $fields, true)) {
                return false;
            }
        }

        $known = [];

        foreach ([...$target->options(), ...$this->options] as $option) {
            $known[$option->key] = $option->values;
        }

        foreach ($mine->options as $key => $value) {
            if (! isset($known[$key]) || ! in_array($value, $known[$key], true)) {
                return false;
            }
        }

        return true;
    }

    public function nameKey(): string
    {
        return 'import::profiles.'.$this->key.'.name';
    }

    public function descriptionKey(): string
    {
        return 'import::profiles.'.$this->key.'.description';
    }

    /**
     * @return array<string, string>
     */
    public function defaultOptions(): array
    {
        $defaults = [];

        foreach ($this->options as $option) {
            $defaults[$option->key] = $option->default;
        }

        return $defaults;
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    public function resolveColumns(array $headers): array
    {
        $normalized = array_map(HeaderNormalizer::normalize(...), $headers);
        $used = [];
        $resolved = [];

        foreach ($this->columns as $column) {
            foreach ($normalized as $index => $header) {
                if ($header !== '' && ! isset($used[$index]) && in_array($header, $column->headers, true)) {
                    $resolved[$column->id] = $index;
                    $used[$index] = true;

                    break;
                }
            }
        }

        return $resolved;
    }

    /**
     * @param  array<string, int>  $resolved
     * @return list<string>
     */
    public function missingRequired(array $resolved): array
    {
        $missing = [];

        foreach ($this->columns as $column) {
            if ($column->required && ! isset($resolved[$column->id])) {
                $missing[] = $column->id;
            }
        }

        return $missing;
    }
}
