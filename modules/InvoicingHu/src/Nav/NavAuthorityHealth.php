<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use FountainTrade\Invoicing\Contracts\Country\AuthorityHealth;
use FountainTrade\Invoicing\Contracts\Country\AuthorityHealthReport;

final readonly class NavAuthorityHealth implements AuthorityHealth
{
    public function __construct(private NavOutageBreaker $breaker, private NavCallStats $stats) {}

    public function report(int $hours): AuthorityHealthReport
    {
        $hours = max(1, min(NavCallStats::MAX_HOURS, $hours));

        return new AuthorityHealthReport($hours, $this->breaker->openOutages(), $this->stats->operations($hours));
    }
}
