<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Contracts;

interface IssuanceDeadlineHealth
{
    public function report(): IssuanceDeadlineReport;
}
