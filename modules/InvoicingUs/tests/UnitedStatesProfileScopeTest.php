<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUs\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\DocumentExchangeRate;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingUs\Profile\UnitedStatesInvoiceProfile;
use FountainTrade\InvoicingUs\Tests\Concerns\BuildsAmericanDrafts;
use FountainTrade\InvoicingUs\Tests\Fakes\ArrayFeatureFlags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitedStatesProfileScopeTest extends TestCase
{
    use BuildsAmericanDrafts;

    /**
     * @return array<string, array{callable(self): DocumentDraft, string, string}>
     */
    public static function rejected(): array
    {
        return [
            'foreign currency' => [static fn (self $t) => $t->draft(['currencyCode' => 'EUR']), 'currency_code', 'currency_not_supported'],
            'exchange rate' => [static fn (self $t) => $t->draft(['exchangeRate' => new DocumentExchangeRate('1.000000', 'manual', CarbonImmutable::parse('2026-12-14'))]), 'exchange_rate', 'not_allowed_for_document_currency'],
            'no invoice date' => [static fn (self $t) => $t->draft(['invoiceDate' => null]), 'invoice_date', 'required'],
            'no due date' => [static fn (self $t) => $t->draft(['dueDate' => null]), 'due_date', 'required'],
            'unsupported language' => [static fn (self $t) => $t->draft(['languageCode' => 'hu']), 'language_code', 'language_not_supported'],
            'cash accounting' => [static fn (self $t) => $t->draft(['cashAccounting' => true]), 'cash_accounting', 'cash_accounting_not_supported'],
            'storno without an original' => [static fn (self $t) => $t->draft(['type' => InvoiceType::Storno]), 'original_invoice_id', 'required'],
            'no lines' => [static fn (self $t) => $t->draft(['lines' => []]), 'lines', 'required'],
            'foreign seller' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['countryCode' => 'HU'])]), 'seller.country_code', 'seller_country_not_supported'],
            'seller without a name' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['legalName' => ' '])]), 'seller.legal_name', 'required'],
            'seller without a street' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['streetName' => ''])]), 'seller.street_name', 'required'],
            'seller without a city' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['city' => ''])]), 'seller.city', 'required'],
            'seller without a state' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['state' => null])]), 'seller.state', 'required'],
            'seller without a zip code' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['postalCode' => ''])]), 'seller.postal_code', 'required'],
            'seller with an eu number' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['euVatNumber' => 'DE123456789'])]), 'seller.eu_vat_number', 'not_applicable'],
            'seller with an unknown state code' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['state' => 'XX'])]), 'seller.state', 'state_invalid'],
            'seller with a spelled out state' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['state' => 'Texas'])]), 'seller.state', 'state_invalid'],
            'seller with a lowercase state' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['state' => 'tx'])]), 'seller.state', 'state_invalid'],
            'seller with a short zip code' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['postalCode' => '7870'])]), 'seller.postal_code', 'zip_invalid'],
            'seller with a lettered zip code' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['postalCode' => 'ABCDE'])]), 'seller.postal_code', 'zip_invalid'],
            'seller with a malformed zip plus four' => [static fn (self $t) => $t->draft(['seller' => $t->seller(['postalCode' => '78701-12'])]), 'seller.postal_code', 'zip_invalid'],
            'american buyer with an unknown state code' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['state' => 'ZZ'])]), 'buyer.state', 'state_invalid'],
            'american buyer with a malformed zip code' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['postalCode' => '1000'])]), 'buyer.postal_code', 'zip_invalid'],
            'foreign buyer with a state' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['countryCode' => 'CA', 'postalCode' => 'M5V 2T6', 'state' => 'ON'])]), 'buyer.state', 'not_applicable'],
            'buyer without a name' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['name' => ' '])]), 'buyer.name', 'required'],
            'buyer without a street' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['addressLine' => null])]), 'buyer.address', 'required'],
            'buyer without a city' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['city' => null])]), 'buyer.address', 'required'],
            'buyer without a zip code' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['postalCode' => null])]), 'buyer.address', 'required'],
            'buyer with an eu number' => [static fn (self $t) => $t->draft(['buyer' => $t->buyer(['euVatNumber' => 'DE123456789'])]), 'buyer.eu_vat_number', 'not_applicable'],
            'line without a description' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'sales_tax', 825, 1000, ' ')]]), 'lines.1.description', 'required'],
            'line without a tax name' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, null, 825, 1000)]]), 'lines.1.vat_rate_code', 'required'],
            'line with a malformed tax name' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'Sales Tax', 825, 1000)]]), 'lines.1.vat_rate_code', 'tax_name_invalid'],
            'line with a rate above one hundred percent' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'sales_tax', 10001, 1000)]]), 'lines.1.vat_rate', 'tax_rate_invalid'],
            'line with a negative rate' => [static fn (self $t) => $t->draft(['lines' => [$t->line(1, 'sales_tax', -1, 1000)]]), 'lines.1.vat_rate', 'tax_rate_invalid'],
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
        $this->assertSame([], $profile->validate($this->draft(['lines' => [$this->line(1, 'exempt', 0, 1000)]])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['taxNumber' => '12-3456789']), 'buyer' => $this->buyer(['addressLine' => null, 'street' => 'Broadway', 'countryCode' => 'CA'])])));
        $this->assertSame([], $profile->validate($this->draft(['buyer' => $this->buyer(['state' => 'NY', 'postalCode' => '10001-1234'])])));
        $this->assertSame([], $profile->validate($this->draft(['buyer' => $this->buyer(['state' => null])])));
        $this->assertSame([], $profile->validate($this->draft(['seller' => $this->seller(['state' => 'DC', 'postalCode' => '20001-0001'])])));
        $this->assertSame([], $profile->validate($this->draft(['type' => InvoiceType::Storno, 'originalInvoiceId' => 5, 'languageCode' => null])));
        $this->assertSame([], $profile->validate($this->draft(['lines' => [$this->line(1, 'sales_tax', 10000, 1000)]])));
    }

    public function test_the_profile_prints_no_legal_text_and_registers_no_tax_authority_wording(): void
    {
        $profile = $this->profile();

        $this->assertSame([], $profile->legalTexts($this->draft()));

        foreach ($profile->template()->labelKeys as $key) {
            $this->assertStringStartsWith('invoicing-us::', $key);
        }
    }

    public function test_every_state_code_is_two_uppercase_letters_without_duplicates(): void
    {
        $states = UnitedStatesInvoiceProfile::STATES;

        $this->assertSame($states, array_values(array_unique($states)));
        $this->assertContains('PR', $states);
        $this->assertCount(57, $states);

        foreach ($states as $state) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $state);
        }
    }

    public function test_the_disclosure_carries_the_unconfirmed_profile_notice(): void
    {
        $notices = $this->profile()->disclosure()->notices;

        $this->assertSame(['invoicing-us::disclosure.notices.confirmation_pending'], $notices);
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
        $this->assertSame([UnitedStatesInvoiceProfile::FLAG_DISABLED], array_map(static fn ($issue) => $issue->code, $this->profile()->readiness(7)));
        $this->assertSame([], (new UnitedStatesInvoiceProfile(new ArrayFeatureFlags([UnitedStatesInvoiceProfile::FLAG => ['7']])))->readiness(7));
        $this->assertSame([UnitedStatesInvoiceProfile::FLAG_DISABLED], array_map(static fn ($issue) => $issue->code, (new UnitedStatesInvoiceProfile(new ArrayFeatureFlags([UnitedStatesInvoiceProfile::FLAG => ['7']])))->readiness(8)));
    }

    private function profile(): UnitedStatesInvoiceProfile
    {
        return new UnitedStatesInvoiceProfile(new ArrayFeatureFlags);
    }
}
