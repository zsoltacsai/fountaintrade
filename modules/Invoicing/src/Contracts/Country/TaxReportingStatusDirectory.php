<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface TaxReportingStatusDirectory
{
    public function forInvoice(int $invoiceId): ?TaxReportingStatus;

    /**
     * @param  list<int>  $invoiceIds
     * @return array<int, TaxReportingStatus>
     */
    public function forInvoices(array $invoiceIds): array;
}
