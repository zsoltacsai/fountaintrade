<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface DailyClosingDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?DailyClosingData;

    /**
     * @return list<DailyClosingData>
     *
     * @throws MissingTenantContext
     */
    public function recent(int $limit = 30): array;

    /**
     * @return list<DailyClosingData>
     *
     * @throws MissingTenantContext
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array;
}
