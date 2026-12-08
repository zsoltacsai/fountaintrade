<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

interface TenantFinalization
{
    public const string ACTION = 'tenant.finalized';

    /**
     * @return list<int>
     */
    public function finalizeDue(?CarbonImmutable $now = null, bool $dryRun = false): array;
}
