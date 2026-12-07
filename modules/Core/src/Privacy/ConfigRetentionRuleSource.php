<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionBasis;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class ConfigRetentionRuleSource implements RetentionRuleSource
{
    public function __construct(private ConfigRepository $config) {}

    /**
     * @return list<RetentionRule>
     */
    public function rules(): array
    {
        $definitions = $this->config->get('core_retention.rules');
        $rules = [];

        foreach (is_array($definitions) ? $definitions : [] as $definition) {
            if (is_array($definition)) {
                $rules[] = $this->build($definition);
            }
        }

        return $rules;
    }

    /**
     * @param  array<array-key, mixed>  $definition
     */
    private function build(array $definition): RetentionRule
    {
        $period = is_array($definition['period'] ?? null) ? $definition['period'] : [];
        $kind = RetentionPeriodKind::from($this->text($period['kind'] ?? null));

        return new RetentionRule(
            id: $this->text($definition['id'] ?? null),
            module: $this->text($definition['module'] ?? null),
            data: $this->text($definition['data'] ?? null),
            periodKind: $kind,
            days: $kind === RetentionPeriodKind::Days ? $this->days($period) : null,
            basis: RetentionBasis::from($this->text($definition['basis'] ?? null)),
            action: RetentionAction::from($this->text($definition['action'] ?? null)),
            accountingException: (bool) ($definition['accounting'] ?? false),
            enforcedBy: is_string($definition['enforced_by'] ?? null) ? $definition['enforced_by'] : null,
            note: is_string($definition['note'] ?? null) ? $definition['note'] : null,
        );
    }

    /**
     * @param  array<array-key, mixed>  $period
     */
    private function days(array $period): int
    {
        $key = $this->text($period['config'] ?? null);
        $value = $key === '' ? ($period['default'] ?? 0) : $this->config->get($key, $period['default'] ?? 0);
        $perUnit = is_numeric($period['days_per_unit'] ?? null) ? (int) $period['days_per_unit'] : 1;

        return is_numeric($value) ? max(0, (int) $value) * $perUnit : 0;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
