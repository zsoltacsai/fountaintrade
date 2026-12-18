<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\ExchangeRates;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ForeignCurrencyUiTest extends TestCase
{
    use PreparesForeignCurrency;
    use RefreshDatabase;

    public function test_the_declaration_page_renders_with_the_stored_declaration(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');

        $this->actingAs($owner)->get(route('invoicing.hu.exchange-rate.show'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('invoicing/hu/ExchangeRate')
            ->where('basis', 'mnb')
            ->where('notified_on', '2026-01-15')
            ->where('locked_until', '2027-12-31')
            ->where('currencies', ['EUR', 'USD']));
    }

    public function test_the_declaration_page_is_empty_before_the_first_declaration(): void
    {
        [, $owner] = $this->foreignTenant();

        $this->actingAs($owner)->get(route('invoicing.hu.exchange-rate.show'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('invoicing/hu/ExchangeRate')
            ->where('basis', null)
            ->where('locked_until', null));
    }

    public function test_the_page_is_closed_to_members_without_the_permission_and_to_tenants_without_the_flag(): void
    {
        [, $manager] = $this->foreignTenant(role: SystemRole::Manager);
        $this->actingAs($manager)->get(route('invoicing.hu.exchange-rate.show'))->assertForbidden();

        [, $unflagged] = $this->foreignTenant(flag: false);
        $this->actingAs($unflagged)->get(route('invoicing.hu.exchange-rate.show'))->assertNotFound();
    }

    public function test_the_form_declares_through_inertia_and_redirects_back_with_a_toast(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();

        $this->actingAs($owner)->from(route('invoicing.hu.exchange-rate.show'))->put(route('invoicing.hu.exchange-rate.declare'), [
            'basis' => 'ecb',
            'notified_on' => '2026-01-15',
            'declaration_confirmed' => true,
        ], $this->inertiaHeaders())->assertRedirect(route('invoicing.hu.exchange-rate.show'));

        $this->assertSame('ecb', DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->value('basis'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing_hu.exchange_rate.declared')->where('tenant_id', $tenantId)->count());
    }

    public function test_the_form_revokes_an_expired_declaration_through_inertia(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');
        DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->update(['declared_at' => '2024-03-01 10:00:00']);

        $this->actingAs($owner)->from(route('invoicing.hu.exchange-rate.show'))->delete(route('invoicing.hu.exchange-rate.revoke'), [], $this->inertiaHeaders())
            ->assertRedirect(route('invoicing.hu.exchange-rate.show'));

        $this->assertSame(0, DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_locked_declaration_is_refused_with_a_translated_message_on_the_form(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');
        DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->update(['declared_at' => now()]);

        $this->actingAs($owner)->from(route('invoicing.hu.exchange-rate.show'))->put(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'manual'], $this->inertiaHeaders())
            ->assertRedirect(route('invoicing.hu.exchange-rate.show'))
            ->assertSessionHasErrors(['basis' => __('invoicing-hu::exchange-rate.errors.basis_locked')]);

        $response = $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'manual'])->assertUnprocessable();
        $this->assertSame(__('invoicing-hu::exchange-rate.errors.basis_locked'), $response->json('errors.basis.0'));
        $this->assertStringNotContainsString('invoicing-hu::', (string) $response->json('errors.basis.0'));
    }

    public function test_the_invoice_list_offers_the_currencies_the_basis_and_the_declaration_link_to_the_owner(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'ecb');

        $this->actingAs($owner)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('foreignCurrency', ['tax_currency' => 'HUF', 'currencies' => ['EUR', 'USD'], 'basis' => 'ecb'])
            ->where('exchangeRateSettingsUrl', route('invoicing.hu.exchange-rate.show')));
    }

    public function test_the_invoice_list_reports_a_missing_declaration_as_no_basis(): void
    {
        [, $owner] = $this->foreignTenant();

        $this->actingAs($owner)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('foreignCurrency.basis', null)
            ->where('foreignCurrency.currencies', ['EUR', 'USD']));
    }

    public function test_a_member_without_the_declaration_permission_sees_the_currencies_but_no_link(): void
    {
        [$tenantId, $manager] = $this->foreignTenant(role: SystemRole::Manager);
        $this->declareBasis($tenantId, 'manual');

        $this->actingAs($manager)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('foreignCurrency.basis', 'manual')
            ->where('exchangeRateSettingsUrl', null));
    }

    public function test_a_tenant_without_the_flag_gets_no_foreign_currency_options(): void
    {
        [, $owner] = $this->foreignTenant(flag: false);

        $this->actingAs($owner)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('foreignCurrency', null)
            ->where('exchangeRateSettingsUrl', null));
    }

    public function test_a_platform_without_any_enabled_foreign_currency_offers_nothing_even_with_the_flag(): void
    {
        [, $owner] = $this->foreignTenant();
        config(['invoicing-hu.foreign_currencies' => ['HUF']]);

        $this->actingAs($owner)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('foreignCurrency', null)
            ->where('exchangeRateSettingsUrl', null));
    }

    public function test_the_list_formats_the_vat_in_forints_of_a_foreign_currency_invoice(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->seedRates();
        $this->declareBasis($tenantId, 'mnb');

        $this->actingAs($owner)->postJson(route('invoicing.store'), [
            'buyer_name' => 'Kiss Anna',
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => '1051',
            'buyer_city' => 'Budapest',
            'buyer_address_line' => 'Fő utca 1.',
            'currency_code' => 'EUR',
            'fulfillment_date' => '2026-12-14',
            'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '100.00', 'vat_rate_bp' => 2700]],
        ])->assertCreated();

        $listed = $this->actingAs($owner)->getJson(route('invoicing.index'))->assertOk()->json('invoices.0');

        $this->assertSame(Money::ofMinor(9940, 'HUF')->format(app()->getLocale()), $listed['tax_total_tax_currency_formatted']);
        $this->assertSame('368.130000', $listed['exchange_rate']);
    }

    public function test_a_forint_invoice_has_no_vat_in_forints_line(): void
    {
        [, $owner] = $this->foreignTenant(flag: false);

        $this->actingAs($owner)->postJson(route('invoicing.store'), [
            'buyer_name' => 'Kiss Anna',
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => '1051',
            'buyer_city' => 'Budapest',
            'buyer_address_line' => 'Fő utca 1.',
            'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700]],
        ])->assertCreated();

        $this->assertNull($this->actingAs($owner)->getJson(route('invoicing.index'))->json('invoices.0.tax_total_tax_currency_formatted'));
    }

    /**
     * @return array<string, string>
     */
    private function inertiaHeaders(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion(), 'X-Tenant-Selection' => (string) session('core.tenant.key')];
    }
}
