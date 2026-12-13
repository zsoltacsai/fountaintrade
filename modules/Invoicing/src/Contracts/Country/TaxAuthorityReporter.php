<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

interface TaxAuthorityReporter
{
    public function submit(IssuedDocumentData $document): TaxReportReceipt;

    public function check(TaxReportReceipt $receipt): TaxReportOutcome;

    public function recover(IssuedDocumentData $document, CarbonImmutable $sentAt): ?TaxReportReceipt;
}
