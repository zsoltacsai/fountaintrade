<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Profile;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcome;
use FountainTrade\Invoicing\Contracts\Country\TaxReportReceipt;

final readonly class UnavailableTaxAuthorityReporter implements TaxAuthorityReporter
{
    public function submit(IssuedDocumentData $document): TaxReportReceipt
    {
        throw ReportingUnavailable::notImplemented();
    }

    public function check(TaxReportReceipt $receipt): TaxReportOutcome
    {
        throw ReportingUnavailable::notImplemented();
    }

    public function recover(IssuedDocumentData $document, CarbonImmutable $sentAt): ?TaxReportReceipt
    {
        throw ReportingUnavailable::notImplemented();
    }
}
