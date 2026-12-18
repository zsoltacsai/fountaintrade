<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Contracts;

interface OwnOperations
{
    public function report(int $hours): OwnOperationsReport;
}
