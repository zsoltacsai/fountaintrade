<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Operations;

use Carbon\CarbonImmutable;

interface DeliveryHealth
{
    public function report(CarbonImmutable $since): DeliveryHealthReport;
}
