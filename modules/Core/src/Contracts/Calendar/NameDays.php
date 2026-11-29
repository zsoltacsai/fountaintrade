<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Calendar;

use Carbon\CarbonImmutable;

interface NameDays
{
    /**
     * @return list<string>
     */
    public function forDate(CarbonImmutable $date): array;

    public function supports(string $locale): bool;
}
