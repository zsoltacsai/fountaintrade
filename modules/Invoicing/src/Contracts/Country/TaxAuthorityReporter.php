<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

interface TaxAuthorityReporter
{
    /**
     * @throws TaxReportNotSent when the request certainly did not reach the authority
     */
    public function submit(IssuedDocumentData $document): TaxReportReceipt;

    public function check(TaxReportReceipt $receipt): TaxReportOutcome;

    public function recover(IssuedDocumentData $document, CarbonImmutable $sentAt): ?TaxReportReceipt;
}
