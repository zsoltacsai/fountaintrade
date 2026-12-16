<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Profile\HungarianTaxNumber;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Fakes\ArrayFeatureFlags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HungarianProfileScopeTest extends TestCase
{
    use BuildsHungarianDrafts;

    /**
     * @return array<string, array{callable(self): DocumentDraft, string, string}>
     */
    public static function rejected(): array
    {
        return [
            'foreign currency' => [static fn (self $t) => $t->draft(['currencyCode' => 'EUR']), 'currency_code', 'foreign_currency_not_supported'],
            'foreign buyer' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['countryCode' => 'DE'])]), 'buyer.country_code', 'foreign_buyer_not_supported'],
            'community buyer' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['euVatNumber' => 'DE123456789'])]), 'buyer.eu_vat_number', 'community_buyer_not_supported'],
            'other buyer status' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['taxpayerStatus' => BuyerTaxpayerStatus::Other])]), 'buyer.taxpayer_status', 'buyer_status_not_supported'],
            'unknown buyer status' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['taxpayerStatus' => null])]), 'buyer.taxpayer_status', 'required'],
            'domestic taxpayer without a tax number' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['taxNumber' => null])]), 'buyer.tax_number', 'required_for_domestic_taxpayer'],
            'domestic taxpayer with a malformed tax number' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['taxNumber' => '1234'])]), 'buyer.tax_number', HungarianTaxNumber::FORMAT],
            'domestic taxpayer with a wrong check digit' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['taxNumber' => '12345678-2-42'])]), 'buyer.tax_number', HungarianTaxNumber::CHECK_DIGIT],
            'buyer without an address' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['city' => null])]), 'buyer.address', 'required'],
            'buyer without a name' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['name' => ' '])]), 'buyer.name', 'required'],
            'foreign seller' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['countryCode' => 'DE'])]), 'seller.country_code', 'seller_country_not_supported'],
            'seller without a tax number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['taxNumber' => null])]), 'seller.tax_number', 'required'],
            'seller with a wrong check digit' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['taxNumber' => '12345678-2-42'])]), 'seller.tax_number', HungarianTaxNumber::CHECK_DIGIT],
            'cash accounting seller status' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['vatStatus' => 'cash_accounting'])]), 'seller.vat_status', 'vat_status_not_supported'],
            'kata seller status' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['vatStatus' => 'kata'])]), 'seller.vat_status', 'vat_status_not_supported'],
            'group taxpayer' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['groupTaxNumber' => '17781234-5-44'])]), 'seller.group_tax_number', 'group_taxpayer_not_supported'],
            'cash accounting draft' => [static fn (self $t) => $t->draft(['cashAccounting' => true]), 'cash_accounting', 'cash_accounting_not_supported'],
            'zero rate' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'zero', 0, 0)]]), 'lines.1.vat_rate_code', 'vat_code_not_supported'],
            'object exempt' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'tam', 0, 0)]]), 'lines.1.vat_rate_code', 'vat_code_not_supported'],
            'reverse charge code' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'reverse_charge', 0, 0)]]), 'lines.1.vat_rate_code', 'vat_code_not_supported'],
            'unknown rate code' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'HU_STANDARD', 2700, 270)]]), 'lines.1.vat_rate_code', 'vat_code_not_supported'],
            'missing rate code' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, null, 2700, 270)]]), 'lines.1.vat_rate_code', 'required'],
            'rate and code mismatch' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'standard', 1800, 180)]]), 'lines.1.vat_rate', 'vat_rate_mismatch'],
            'exempt code for a general seller' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'aam', 0, 0)]]), 'lines.1.vat_rate_code', 'exempt_code_requires_exempt_seller'],
            'standard code for an exempt seller' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['vatStatus' => 'vat_exempt'])]), 'lines.1.vat_rate_code', 'exempt_seller_requires_exempt_code'],
            'exempt line with vat' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['vatStatus' => 'vat_exempt']), 'lines' => [$t->line(1, 'aam', 0, 5)]]), 'lines.1.vat_total', 'exempt_line_has_vat'],
            'line without a unit' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'standard', 2700, 270, null)]]), 'lines.1.unit', 'required'],
            'no lines' => [static fn (self $t) => $t->draft(['lines' => []]), 'lines', 'required'],
            'no invoice date' => [static fn (self $t) => $t->draft(['invoiceDate' => null]), 'invoice_date', 'required'],
            'no fulfillment date' => [static fn (self $t) => $t->draft(['fulfillmentDate' => null]), 'fulfillment_date', 'required'],
            'no payment method' => [static fn (self $t) => $t->draft(['paymentMethod' => null]), 'payment_method', 'required'],
            'unsupported language' => [static fn (self $t) => $t->draft(['languageCode' => 'de']), 'language_code', 'language_not_supported'],
            'storno without an original' => [static fn (self $t) => $t->draft(['type' => InvoiceType::Storno]), 'original_invoice_id', 'required'],
        ];
    }

    /**
     * @param  callable(self): DocumentDraft  $build
     */
    #[DataProvider('rejected')]
    public function test_every_case_outside_the_first_release_scope_is_rejected_with_a_field_level_violation(callable $build, string $field, string $code): void
    {
        $violations = $this->profile()->validate($build($this));

        $this->assertContainsEquals(new ProfileViolation($field, $code), $violations);
    }

    public function test_the_supported_cases_have_no_violations(): void
    {
        $profile = $this->profile();
        $exempt = $this->seller(['vatStatus' => 'vat_exempt']);
        $exemptLines = [$this->line(1, 'aam', 0, 0), $this->line(2, 'aam', 0, 0)];

        $this->assertSame([], $profile->validate($this->draft()));
        $this->assertSame([], $profile->validate($this->draft(['buyer' => $this->privateBuyer()])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $exempt, 'lines' => $exemptLines])));
        $this->assertSame([], $profile->validate($this->draft(['languageCode' => 'en', 'dueDate' => null, 'appearance' => null])));
        $this->assertSame([], $profile->validate($this->draft(['type' => InvoiceType::Storno, 'originalInvoiceId' => 5])));
        $this->assertSame([], $profile->validate($this->draft(['buyer' => $this->buyer(['taxNumber' => '98765434213'])])));
    }

    public function test_all_three_vat_rates_and_the_exempt_code_are_the_profile_codes(): void
    {
        $this->assertSame(['standard', 'reduced_1', 'reduced_2', 'aam'], $this->profile()->vatCodes());
    }

    public function test_the_exempt_seller_text_is_a_translation_key_with_a_legal_reference_and_a_general_seller_has_none(): void
    {
        $profile = $this->profile();
        $texts = $profile->legalTexts($this->draft(['seller' => $this->seller(['vatStatus' => 'vat_exempt'])]));

        $this->assertCount(1, $texts);
        $this->assertSame('invoicing-hu::legal.subject_exempt', $texts[0]->translationKey);
        $this->assertNotNull($texts[0]->legalReference);
        $this->assertSame([], $profile->legalTexts($this->draft()));
    }

    public function test_the_numbering_is_gapless_and_shared_between_the_document_types(): void
    {
        $rules = $this->profile()->numbering();

        $this->assertTrue($rules->gaplessRequired);
        $this->assertTrue($rules->sharedSeriesForAllTypes);
        $this->assertTrue($rules->accepts('FT/2026-000001'));
        $this->assertFalse($rules->accepts('FT 2026 1'));
    }

    protected function line(int $id, ?string $code, int $rate, int $vat, ?string $unit = 'db'): InvoiceLineData
    {
        return new InvoiceLineData($id, 'Item '.$id, '1', 1000, $rate, 1000, $vat, 1000 + $vat, $unit, $code, VatTreatment::Unclassified);
    }

    private function profile(): HungarianInvoiceProfile
    {
        return new HungarianInvoiceProfile(new ArrayFeatureFlags);
    }
}
