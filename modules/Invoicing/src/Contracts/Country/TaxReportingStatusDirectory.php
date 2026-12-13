<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface TaxReportingStatusDirectory
{
    public function forInvoice(int $invoiceId): ?TaxReportingStatus;
}
