<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\TaxReportReceipt;
use FountainTrade\Invoicing\Contracts\Testing\AbstractCountryProfileContract;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Profile\ReportingUnavailable;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Fakes\ArrayFeatureFlags;

final class HungarianProfileContractTest extends AbstractCountryProfileContract
{
    use BuildsHungarianDrafts;

    protected function profile(): InvoiceCountryProfile
    {
        return new HungarianInvoiceProfile(new ArrayFeatureFlags);
    }

    protected function validDraft(): DocumentDraft
    {
        return $this->draft();
    }

    protected function invalidDraft(): DocumentDraft
    {
        return $this->draft(['currencyCode' => 'EUR', 'buyer' => $this->buyer(['name' => ' '])]);
    }

    protected function sampleDocumentNumber(): string
    {
        return 'FT-2026-000001';
    }

    public function test_the_reporter_submits_checks_and_recovers_with_the_contracted_types(): void
    {
        $profile = $this->profile();
        $reporter = $profile->reporter();

        $this->assertSame(CountryAssurance::TaxAuthorityReporting, $profile->assurance());
        $this->assertNotNull($reporter);
        $document = new IssuedDocumentData($this->validDraft(), 'FT-2026-000001', CarbonImmutable::parse('2026-12-14 10:00:00'), $profile->version(), hash('sha256', 'payload'));

        $this->expectException(ReportingUnavailable::class);
        $reporter->submit($document);
    }

    public function test_the_unavailable_reporter_refuses_every_operation(): void
    {
        $reporter = $this->profile()->reporter();
        $this->assertNotNull($reporter);
        $document = new IssuedDocumentData($this->validDraft(), 'FT-2026-000001', CarbonImmutable::parse('2026-12-14 10:00:00'), '1.0.0', hash('sha256', 'payload'));
        $receipt = new TaxReportReceipt('ref', CarbonImmutable::parse('2026-12-14 10:00:00'));

        foreach ([
            static fn () => $reporter->submit($document),
            static fn () => $reporter->check($receipt),
            static fn () => $reporter->recover($document, $receipt->sentAt),
        ] as $call) {
            try {
                $call();
                $this->fail('The reporter must refuse.');
            } catch (ReportingUnavailable) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
