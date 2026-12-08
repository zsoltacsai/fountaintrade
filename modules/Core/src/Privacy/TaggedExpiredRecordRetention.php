<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordRetention;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionPolicy;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class TaggedExpiredRecordRetention implements ExpiredRecordRetention
{
    public function __construct(
        private Container $container,
        private RetentionPolicy $policy,
        private PrivacyRegimes $regimes,
        private AuditLog $audit,
        private ConfigRepository $config,
        private LoggerInterface $logger,
    ) {}

    public function anonymizeExpired(?CarbonImmutable $now = null, bool $dryRun = false): array
    {
        $now ??= CarbonImmutable::now();
        $anonymizers = $this->anonymizers();
        $results = [];

        if ($anonymizers === []) {
            return $results;
        }

        Tenant::query()->withTrashed()->orderBy('id')->each(function (Tenant $tenant) use ($anonymizers, $now, $dryRun, &$results): void {
            foreach ($anonymizers as $anonymizer) {
                $cutoff = $this->cutoffFor($anonymizer->ruleId(), $tenant->country_code, $now);

                if ($cutoff === null) {
                    continue;
                }

                $outcome = $dryRun ? null : $this->run($anonymizer, $tenant->id, $cutoff);

                if (! $dryRun && $outcome === null) {
                    continue;
                }

                $results[] = [
                    'tenant_id' => $tenant->id,
                    'rule' => $anonymizer->ruleId(),
                    'cutoff' => $cutoff->toDateString(),
                    'outcome' => $outcome,
                ];
            }
        });

        return $results;
    }

    public function cutoffFor(string $ruleId, string $countryCode, CarbonImmutable $now): ?CarbonImmutable
    {
        try {
            $rule = $this->policy->rule($ruleId);

            if ($rule === null || ! $rule->accountingException || $rule->periodKind !== RetentionPeriodKind::Accounting) {
                return null;
            }

            $regime = $this->regimes->forCountry($countryCode);

            if ($regime->accountingRetentionYears <= 0) {
                return null;
            }

            if (! $regime->accountingRetentionVerified && ! (bool) $this->config->get('core_retention.allow_unverified_accounting_retention', false)) {
                $this->logger->warning('retention.unverified_accounting_period_skipped', ['rule' => $ruleId, 'country' => $countryCode]);

                return null;
            }

            $cutoff = $now->subYears($regime->accountingRetentionYears)->startOfYear();

            return $this->policy->mayDelete($ruleId, $cutoff->subSecond(), $countryCode, $now) ? $cutoff : null;
        } catch (Throwable $error) {
            report($error);

            return null;
        }
    }

    /**
     * @return list<ExpiredRecordAnonymizer>
     */
    private function anonymizers(): array
    {
        return array_values(array_filter(
            iterator_to_array($this->container->tagged(ExpiredRecordAnonymizer::TAG), false),
            static fn (mixed $anonymizer): bool => $anonymizer instanceof ExpiredRecordAnonymizer,
        ));
    }

    private function run(ExpiredRecordAnonymizer $anonymizer, int $tenantId, CarbonImmutable $cutoff): ?ErasureOutcome
    {
        try {
            $outcome = $anonymizer->anonymizeBefore($tenantId, $cutoff);
        } catch (Throwable $error) {
            report($error);

            return null;
        }

        if ($outcome->anonymized > 0 || $outcome->deleted > 0) {
            $this->audit->record(new AuditEntry(
                action: self::ACTION,
                tenantId: $tenantId,
                actorType: 'system',
                subjectType: 'retention_rule',
                subjectId: $anonymizer->ruleId(),
                context: ['cutoff' => $cutoff->toDateString(), 'outcome' => $outcome->toArray()],
            ));
        }

        return $outcome;
    }
}
