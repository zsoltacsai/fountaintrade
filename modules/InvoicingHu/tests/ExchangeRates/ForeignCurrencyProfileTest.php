<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\ExchangeRates;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\DocumentExchangeRate;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Providers\InvoicingHuServiceProvider;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ForeignCurrencyProfileTest extends TestCase
{
    use BuildsHungarianDrafts;
    use PreparesForeignCurrency;
    use RefreshDatabase;

    public function test_a_euro_document_with_a_rate_matching_the_declared_basis_is_valid(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');

        $this->assertSame([], $this->violations($this->foreignDraft($tenantId)));
        $this->assertSame([], $this->violations($this->foreignDraft($tenantId, source: 'manual:OTP Bank', declared: 'manual')));
    }

    public function test_the_profile_offers_the_configured_foreign_currencies_next_to_the_forint(): void
    {
        $this->assertSame(['HUF', 'EUR', 'USD'], $this->profile()->currencies());
        $this->assertSame('HUF', $this->profile()->taxCurrency());
    }

    public function test_a_tenant_without_the_flag_or_with_an_unsupported_currency_is_refused(): void
    {
        [$flagged] = $this->foreignTenant();
        [$unflagged] = $this->foreignTenant(flag: false);
        $this->declareBasis($flagged, 'mnb');
        $this->declareBasis($unflagged, 'mnb');

        $this->assertSame(['currency_code:foreign_currency_flag_disabled'], $this->violations($this->foreignDraft($unflagged)));
        $this->assertSame(['currency_code:foreign_currency_not_supported'], $this->violations($this->foreignDraft($flagged, currency: 'JPY')));
        $this->assertSame(['currency_code:foreign_currency_not_supported'], $this->violations($this->foreignDraft($flagged, currency: 'CHF')));
    }

    public function test_a_missing_or_malformed_rate_and_an_unknown_source_are_refused(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');

        $this->assertSame(['exchange_rate:required'], $this->violations($this->foreignDraft($tenantId, rate: null)));
        $this->assertSame(['exchange_rate:invalid'], $this->violations($this->foreignDraft($tenantId, rate: '0.000000')));
        $this->assertSame(['exchange_rate:invalid'], $this->violations($this->foreignDraft($tenantId, rate: '368,13')));
        $this->assertSame(['exchange_rate:invalid'], $this->violations($this->foreignDraft($tenantId, rate: '368.1234567')));
        $this->assertSame(['exchange_rate_source:invalid'], $this->violations($this->foreignDraft($tenantId, source: 'bank')));
    }

    public function test_an_official_source_needs_the_matching_declaration_of_the_tenant(): void
    {
        [$tenantId] = $this->foreignTenant();

        $this->assertSame(['exchange_rate_source:basis_not_declared'], $this->violations($this->foreignDraft($tenantId)));

        $this->declareBasis($tenantId, 'ecb');
        $this->assertSame(['exchange_rate_source:basis_not_declared'], $this->violations($this->foreignDraft($tenantId, source: 'mnb')));
        $this->assertSame([], $this->violations($this->foreignDraft($tenantId, source: 'ecb')));
        $this->assertSame(['exchange_rate_source:basis_not_declared'], $this->violations($this->foreignDraft($tenantId, source: 'manual:Bank')));
    }

    public function test_a_correction_uses_the_rate_of_the_original_and_is_not_checked_against_the_current_declaration(): void
    {
        [$tenantId] = $this->foreignTenant();

        $storno = $this->foreignDraft($tenantId, type: InvoiceType::Storno);
        $this->assertSame([], $this->violations($storno));
        $this->assertSame(['exchange_rate:required'], $this->violations($this->foreignDraft($tenantId, type: InvoiceType::Storno, rate: null)));
    }

    public function test_a_forint_document_must_not_carry_a_rate(): void
    {
        [$tenantId] = $this->foreignTenant();

        $this->assertSame(['exchange_rate:not_allowed_for_tax_currency'], $this->violations($this->draft(['tenantId' => $tenantId, 'exchangeRate' => new DocumentExchangeRate('1.000000', 'mnb', CarbonImmutable::parse('2026-12-14'))])));
        $this->assertSame([], $this->violations($this->draft(['tenantId' => $tenantId])));
    }

    protected function foreignDraft(int $tenantId, string $currency = 'EUR', ?string $rate = '368.130000', string $source = 'mnb', ?string $declared = null, InvoiceType $type = InvoiceType::Normal): DocumentDraft
    {
        if ($declared !== null) {
            $this->declareBasis($tenantId, $declared);
        }

        return $this->draft([
            'tenantId' => $tenantId,
            'type' => $type,
            'originalInvoiceId' => $type === InvoiceType::Normal ? null : 5,
            'currencyCode' => $currency,
            'exchangeRate' => $rate === null ? null : new DocumentExchangeRate($rate, $source, CarbonImmutable::parse('2026-12-14')),
        ]);
    }

    /**
     * @return list<string>
     */
    private function violations(DocumentDraft $draft): array
    {
        return array_map(static fn (ProfileViolation $violation): string => $violation->field.':'.$violation->code, $this->profile()->validate($draft));
    }

    private function profile(): HungarianInvoiceProfile
    {
        return $this->app->make(InvoicingHuServiceProvider::PROFILE_BINDING);
    }
}
