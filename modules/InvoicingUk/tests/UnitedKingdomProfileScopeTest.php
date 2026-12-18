<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUk\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\DocumentExchangeRate;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingUk\Profile\UnitedKingdomInvoiceProfile;
use FountainTrade\InvoicingUk\Tests\Concerns\BuildsBritishDrafts;
use FountainTrade\InvoicingUk\Tests\Fakes\ArrayFeatureFlags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitedKingdomProfileScopeTest extends TestCase
{
    use BuildsBritishDrafts;

    /**
     * @return array<string, array{callable(self): DocumentDraft, string, string}>
     */
    public static function rejected(): array
    {
        return [
            'foreign currency' => [static fn (self $t) => $t->draft(['currencyCode' => 'EUR']), 'currency_code', 'currency_not_supported'],
            'dollars' => [static fn (self $t) => $t->draft(['currencyCode' => 'USD']), 'currency_code', 'currency_not_supported'],
            'exchange rate' => [static fn (self $t) => $t->draft(['exchangeRate' => new DocumentExchangeRate('1.000000', 'manual', CarbonImmutable::parse('2026-12-14'))]), 'exchange_rate', 'not_allowed_for_document_currency'],
            'no invoice date' => [static fn (self $t) => $t->draft(['invoiceDate' => null]), 'invoice_date', 'required'],
            'unsupported language' => [static fn (self $t) => $t->draft(['languageCode' => 'hu']), 'language_code', 'language_not_supported'],
            'cash accounting' => [static fn (self $t) => $t->draft(['cashAccounting' => true]), 'cash_accounting', 'cash_accounting_not_supported'],
            'storno without an original' => [static fn (self $t) => $t->draft(['type' => InvoiceType::Storno]), 'original_invoice_id', 'required'],
            'modification without an original' => [static fn (self $t) => $t->draft(['type' => InvoiceType::Modification]), 'original_invoice_id', 'required'],
            'no lines' => [static fn (self $t) => $t->draft(['lines' => []]), 'lines', 'required'],
            'foreign seller' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['countryCode' => 'US'])]), 'seller.country_code', 'seller_country_not_supported'],
            'seller without a name' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['legalName' => ' '])]), 'seller.legal_name', 'required'],
            'seller without a street' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['streetName' => ''])]), 'seller.street_name', 'required'],
            'seller without a city' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['city' => ''])]), 'seller.city', 'required'],
            'seller without a postcode' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['postalCode' => ''])]), 'seller.postal_code', 'required'],
            'seller with a malformed postcode' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['postalCode' => '12345'])]), 'seller.postal_code', 'postcode_invalid'],
            'seller with a hungarian postcode' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['postalCode' => '1051'])]), 'seller.postal_code', 'postcode_invalid'],
            'seller with an eu number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['euVatNumber' => 'DE123456789'])]), 'seller.eu_vat_number', 'not_applicable'],
            'seller with a short vat number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['taxNumber' => 'GB12345678'])]), 'seller.tax_number', 'vat_number_invalid'],
            'seller with a hungarian tax number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['taxNumber' => '12345678-2-06'])]), 'seller.tax_number', 'vat_number_invalid'],
            'seller with a lettered vat number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['taxNumber' => 'GB12345678A'])]), 'seller.tax_number', 'vat_number_invalid'],
            'vat charged without a vat number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['taxNumber' => null])]), 'seller.tax_number', 'required_when_vat_charged'],
            'vat charged with a blank vat number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['taxNumber' => '  '])]), 'seller.tax_number', 'required_when_vat_charged'],
            'buyer without a name' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['name' => ' '])]), 'buyer.name', 'required'],
            'buyer without a street' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['addressLine' => null])]), 'buyer.address', 'required'],
            'buyer without a city' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['city' => null])]), 'buyer.address', 'required'],
            'british buyer without a postcode' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['postalCode' => null])]), 'buyer.address', 'required'],
            'british buyer with a malformed postcode' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['postalCode' => 'M1'])]), 'buyer.postal_code', 'postcode_invalid'],
            'line without a description' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'standard', 2000, 1000, ' ')]]), 'lines.1.description', 'required'],
            'line without a vat name' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, null, 2000, 1000)]]), 'lines.1.vat_rate_code', 'required'],
            'line with a malformed vat name' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'Standard Rate', 2000, 1000)]]), 'lines.1.vat_rate_code', 'tax_name_invalid'],
            'line with a rate above one hundred percent' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'standard', 10001, 1000)]]), 'lines.1.vat_rate', 'tax_rate_invalid'],
            'line with a negative rate' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'standard', -1, 1000)]]), 'lines.1.vat_rate', 'tax_rate_invalid'],
        ];
    }

    /**
     * @param  callable(self): DocumentDraft  $build
     */
    #[DataProvider('rejected')]
    public function test_every_missing_or_unsupported_input_is_rejected_with_a_field_level_violation(callable $build, string $field, string $code): void
    {
        $this->assertContainsEquals(new ProfileViolation($field, $code), $this->profile()->validate($build($this)));
    }

    public function test_the_supported_cases_have_no_violations(): void
    {
        $profile = $this->profile();

        $this->assertSame([], $profile->validate($this->draft()));
        $this->assertSame([], $profile->validate($this->draft(['dueDate' => CarbonImmutable::parse('2027-01-13'), 'fulfillmentDate' => null])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['taxNumber' => null]), 'lines' => [$this->line(1, 'zero', 0, 1000)]])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['taxNumber' => 'gb 123 4567 89'])])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['taxNumber' => 'GB123456789123'])])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['taxNumber' => 'XI123456789'])])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['taxNumber' => 'GBGD001'])])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['taxNumber' => 'GBHA599'])])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['postalCode' => 'sw1a1aa'])])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['postalCode' => 'EC1A 1BB'])])));
        $this->assertSame([], $profile->validate($this->draft(['buyer' => $this->buyer(['postalCode' => 'B33 8TH'])])));
        $this->assertSame([], $profile->validate($this->draft(['buyer' => $this->buyer(['addressLine' => null, 'street' => 'Rue de Rivoli', 'countryCode' => 'FR', 'postalCode' => '75001'])])));
        $this->assertSame([], $profile->validate($this->draft(['buyer' => $this->buyer(['countryCode' => 'DE', 'postalCode' => null])])));
        $this->assertSame([], $profile->validate($this->draft(['type' => InvoiceType::Storno, 'originalInvoiceId' => 5, 'languageCode' => null])));
        $this->assertSame([], $profile->validate($this->draft(['lines' => [$this->line(1, 'standard', 10000, 1000)]])));
    }

    public function test_the_profile_prints_no_legal_text_and_registers_no_hungarian_wording(): void
    {
        $profile = $this->profile();

        $this->assertSame([], $profile->legalTexts($this->draft()));

        foreach ($profile->template()->labelKeys as $key) {
            $this->assertStringStartsWith('invoicing-uk::', $key);
        }

        $this->assertSame('uk.invoice', $profile->template()->identifier);
    }

    public function test_the_disclosure_carries_the_unconfirmed_profile_notice_and_names_hmrc_reporting_as_not_done(): void
    {
        $disclosure = $this->profile()->disclosure();

        $this->assertSame(['invoicing-uk::disclosure.notices.confirmation_pending'], $disclosure->notices);
        $this->assertContains('invoicing-uk::disclosure.does_not_perform.reporting', $disclosure->doesNotPerform);
    }

    public function test_the_numbering_is_not_gapless_and_shared_between_the_document_types(): void
    {
        $rules = $this->profile()->numbering();

        $this->assertFalse($rules->gaplessRequired);
        $this->assertTrue($rules->sharedSeriesForAllTypes);
        $this->assertTrue($rules->accepts('INV/2026-000001'));
        $this->assertFalse($rules->accepts('INV 2026 1'));
    }

    public function test_the_readiness_follows_the_flag_of_the_tenant(): void
    {
        $this->assertSame([UnitedKingdomInvoiceProfile::FLAG_DISABLED], array_map(static fn ($issue) => $issue->code, $this->profile()->readiness(7)));
        $this->assertSame([], (new UnitedKingdomInvoiceProfile(new ArrayFeatureFlags([UnitedKingdomInvoiceProfile::FLAG => ['7']])))->readiness(7));
        $this->assertSame([UnitedKingdomInvoiceProfile::FLAG_DISABLED], array_map(static fn ($issue) => $issue->code, (new UnitedKingdomInvoiceProfile(new ArrayFeatureFlags([UnitedKingdomInvoiceProfile::FLAG => ['7']])))->readiness(8)));
    }

    private function profile(): UnitedKingdomInvoiceProfile
    {
        return new UnitedKingdomInvoiceProfile(new ArrayFeatureFlags);
    }
}
