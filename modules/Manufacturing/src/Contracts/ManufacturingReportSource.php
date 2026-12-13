<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface ManufacturingReportSource
{
    /**
     * @return list<CompletionReportRow>
     *
     * @throws MissingTenantContext
     * @throws InvalidProduction
     */
    public function completions(CarbonImmutable $from, CarbonImmutable $to): array;
}
