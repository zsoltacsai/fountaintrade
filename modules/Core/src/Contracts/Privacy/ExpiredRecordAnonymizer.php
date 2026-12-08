<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

interface ExpiredRecordAnonymizer
{
    public const string TAG = 'core.privacy.expired-record-anonymizers';

    public function ruleId(): string;

    public function anonymizeBefore(int $tenantId, CarbonImmutable $recordedBefore): ErasureOutcome;
}
