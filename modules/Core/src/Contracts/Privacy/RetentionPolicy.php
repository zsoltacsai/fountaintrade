<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

interface RetentionPolicy
{
    /**
     * @return list<RetentionRule>
     */
    public function rules(): array;

    public function rule(string $id): ?RetentionRule;

    public function earliestDeletion(string $ruleId, CarbonImmutable $recordedAt, string $countryCode): ?CarbonImmutable;

    public function mayDelete(string $ruleId, CarbonImmutable $recordedAt, string $countryCode, ?CarbonImmutable $now = null): bool;
}
