<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Fakes;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcome;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\Country\TaxReportReceipt;

final class FakeTaxAuthorityReporter implements TaxAuthorityReporter
{
    public function submit(IssuedDocumentData $document): TaxReportReceipt
    {
        return new TaxReportReceipt('fake-'.$document->documentNumber, CarbonImmutable::now());
    }

    public function check(TaxReportReceipt $receipt): TaxReportOutcome
    {
        return new TaxReportOutcome(TaxReportOutcomeKind::Accepted);
    }

    public function recover(IssuedDocumentData $document, CarbonImmutable $sentAt): ?TaxReportReceipt
    {
        return null;
    }
}
