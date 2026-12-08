<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

interface ExpiredRecordRetention
{
    public const string ACTION = 'privacy.retention.anonymized';

    /**
     * @return list<array{tenant_id: int, rule: string, cutoff: string, outcome: ErasureOutcome|null}>
     */
    public function anonymizeExpired(?CarbonImmutable $now = null, bool $dryRun = false): array;

    public function cutoffFor(string $ruleId, string $countryCode, CarbonImmutable $now): ?CarbonImmutable;
}
