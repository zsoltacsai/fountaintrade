<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerData;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookupResult;
use FountainTrade\InvoicingHu\Profile\HungarianIssuanceAdvisor;
use FountainTrade\InvoicingHu\Profile\ProfileWarning;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Fakes\ArrayFeatureFlags;
use FountainTrade\InvoicingHu\Tests\Fakes\RecordingTaxpayerLookup;
use PHPUnit\Framework\TestCase;

final class HungarianIssuanceAdvisorTest extends TestCase
{
    use BuildsHungarianDrafts;

    public function test_a_found_taxpayer_gives_no_warning_and_the_lookup_receives_the_normalised_number(): void
    {
        $lookup = new RecordingTaxpayerLookup(TaxpayerLookupResult::found(new TaxpayerData(self::BUYER_TAX_NUMBER, 'Vevő Zrt.')));
        $advisor = $this->advisor($lookup);

        $this->assertSame([], $advisor->warnings($this->draft(['buyer' => $this->buyer(['taxNumber' => '98765434213'])])));
        $this->assertSame([self::BUYER_TAX_NUMBER], $lookup->lookedUp);
    }

    public function test_an_unknown_taxpayer_and_an_unavailable_lookup_are_warnings_not_violations(): void
    {
        $notFound = $this->advisor(new RecordingTaxpayerLookup(TaxpayerLookupResult::notFound('no')));
        $unavailable = $this->advisor(new RecordingTaxpayerLookup(TaxpayerLookupResult::unavailable('down')));

        $this->assertEquals([new ProfileWarning('buyer.tax_number', 'taxpayer_not_found')], $notFound->warnings($this->draft()));
        $this->assertEquals([new ProfileWarning('buyer.tax_number', 'taxpayer_lookup_unavailable')], $unavailable->warnings($this->draft()));
    }

    public function test_a_missing_lookup_configuration_and_a_private_buyer_are_silent_and_a_private_buyer_is_never_looked_up(): void
    {
        $lookup = new RecordingTaxpayerLookup(TaxpayerLookupResult::notConfigured('none'));
        $advisor = $this->advisor($lookup);

        $this->assertSame([], $advisor->warnings($this->draft()));
        $this->assertSame([], $advisor->warnings($this->draft(['buyer' => $this->privateBuyer()])));
        $this->assertSame([], $advisor->warnings($this->draft(['buyer' => $this->buyer(['taxNumber' => '1234'])])));
        $this->assertSame([self::BUYER_TAX_NUMBER], $lookup->lookedUp);
    }

    public function test_an_invoice_issued_more_than_eight_days_after_the_fulfillment_is_a_warning(): void
    {
        $advisor = $this->advisor(new RecordingTaxpayerLookup(TaxpayerLookupResult::notConfigured('none')));
        $fulfillment = CarbonImmutable::parse('2026-12-01');

        $this->assertSame([], $advisor->warnings($this->draft(['fulfillmentDate' => $fulfillment, 'invoiceDate' => $fulfillment->addDays(8), 'buyer' => $this->privateBuyer()])));
        $this->assertEquals(
            [new ProfileWarning('invoice_date', 'issued_after_eight_days')],
            $advisor->warnings($this->draft(['fulfillmentDate' => $fulfillment, 'invoiceDate' => $fulfillment->addDays(9), 'buyer' => $this->privateBuyer()])),
        );
    }

    public function test_the_advisor_is_silent_and_makes_no_lookup_for_a_tenant_without_the_profile_flag(): void
    {
        $lookup = new RecordingTaxpayerLookup(TaxpayerLookupResult::notFound('no'));
        $advisor = new HungarianIssuanceAdvisor(new ArrayFeatureFlags(['invoicing-hu.profile' => ['99']]), $lookup);

        $this->assertSame([], $advisor->warnings($this->draft(['fulfillmentDate' => CarbonImmutable::parse('2026-01-01')])));
        $this->assertSame([], $lookup->lookedUp);
    }

    private function advisor(RecordingTaxpayerLookup $lookup): HungarianIssuanceAdvisor
    {
        return new HungarianIssuanceAdvisor(new ArrayFeatureFlags(['invoicing-hu.profile' => ['7']]), $lookup);
    }
}
