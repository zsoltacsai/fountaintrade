<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionPolicy;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use Illuminate\Contracts\Container\Container;
use LogicException;

final readonly class TaggedRetentionPolicy implements RetentionPolicy
{
    public function __construct(
        private Container $container,
        private PrivacyRegimes $regimes,
    ) {}

    /**
     * @return list<RetentionRule>
     */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->container->tagged(RetentionRuleSource::TAG) as $source) {
            if (! $source instanceof RetentionRuleSource) {
                continue;
            }

            foreach ($source->rules() as $rule) {
                if (isset($rules[$rule->id])) {
                    throw new LogicException(sprintf('The retention rule "%s" is registered twice.', $rule->id));
                }

                $rules[$rule->id] = $rule;
            }
        }

        ksort($rules);

        return array_values($rules);
    }

    public function rule(string $id): ?RetentionRule
    {
        foreach ($this->rules() as $rule) {
            if ($rule->id === $id) {
                return $rule;
            }
        }

        return null;
    }

    public function earliestDeletion(string $ruleId, CarbonImmutable $recordedAt, string $countryCode): ?CarbonImmutable
    {
        $rule = $this->rule($ruleId);

        if ($rule === null) {
            return null;
        }

        return match ($rule->periodKind) {
            RetentionPeriodKind::Days => $rule->days !== null && $rule->days > 0 ? $recordedAt->addDays($rule->days) : null,
            RetentionPeriodKind::Accounting => $recordedAt->addYears($this->regimes->forCountry($countryCode)->accountingRetentionYears),
            RetentionPeriodKind::AccountLifetime, RetentionPeriodKind::Framework => null,
        };
    }

    public function mayDelete(string $ruleId, CarbonImmutable $recordedAt, string $countryCode, ?CarbonImmutable $now = null): bool
    {
        $earliest = $this->earliestDeletion($ruleId, $recordedAt, $countryCode);

        return $earliest !== null && ($now ?? CarbonImmutable::now())->greaterThanOrEqualTo($earliest);
    }
}
