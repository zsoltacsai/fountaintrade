<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface AuthorityHealth
{
    public function report(int $hours): AuthorityHealthReport;
}
