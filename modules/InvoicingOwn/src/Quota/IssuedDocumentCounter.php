<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Quota;

use Carbon\CarbonImmutable;

interface IssuedDocumentCounter
{
    public function count(CarbonImmutable $from, CarbonImmutable $to): int;
}
