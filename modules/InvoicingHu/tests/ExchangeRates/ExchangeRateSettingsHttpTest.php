<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\ExchangeRates;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ExchangeRateSettingsHttpTest extends TestCase
{
    use PreparesForeignCurrency;
    use RefreshDatabase;

    public function test_the_owner_declares_an_official_basis_with_the_notification_date_and_the_audit_trail_records_it(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();

        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'mnb', 'notified_on' => '2026-01-15', 'declaration_confirmed' => true])
            ->assertOk()
            ->assertJsonPath('basis', 'mnb')
            ->assertJsonPath('notified_on', '2026-01-15')
            ->assertJsonPath('locked_until', '2027-12-31');

        $this->assertSame('mnb', DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->value('basis'));
        $audit = DB::table('core_audit_logs')->where('action', 'invoicing_hu.exchange_rate.declared')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($audit);
        $this->assertSame($owner->id, (int) $audit->actor_id);
        $this->assertStringContainsString('2026-01-15', (string) $audit->context);
    }

    public function test_an_official_basis_needs_the_declaration_and_a_past_notification_date(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $future = CarbonImmutable::now('Europe/Budapest')->addDays(3)->toDateString();

        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'ecb'])->assertUnprocessable()->assertJsonValidationErrors(['notified_on', 'declaration_confirmed']);
        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'ecb', 'notified_on' => '2026-01-15', 'declaration_confirmed' => false])->assertUnprocessable()->assertJsonValidationErrors(['declaration_confirmed']);
        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'ecb', 'notified_on' => $future, 'declaration_confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors(['notified_on']);

        $this->assertSame(0, DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->count());
    }

    public function test_the_manual_basis_needs_no_notification_and_is_never_locked(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();

        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'manual'])->assertOk()->assertJsonPath('basis', 'manual')->assertJsonPath('locked_until', null);
        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'mnb', 'notified_on' => '2026-01-15', 'declaration_confirmed' => true])->assertOk();
        $this->assertSame('mnb', DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->value('basis'));
    }

    public function test_an_official_basis_cannot_be_switched_or_revoked_before_the_end_of_the_following_calendar_year(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');
        DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->update(['declared_at' => now()]);

        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'ecb', 'notified_on' => '2026-01-15', 'declaration_confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors(['basis']);
        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'manual'])->assertUnprocessable()->assertJsonValidationErrors(['basis']);
        $this->actingAs($owner)->deleteJson(route('invoicing.hu.exchange-rate.revoke'))->assertUnprocessable()->assertJsonValidationErrors(['basis']);
        $this->assertSame('mnb', DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->value('basis'));

        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'mnb', 'notified_on' => '2026-02-01', 'declaration_confirmed' => true])->assertOk()->assertJsonPath('notified_on', '2026-02-01');
    }

    public function test_an_old_declaration_can_be_switched_and_revoked_with_an_audit_entry(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');
        DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->update(['declared_at' => '2024-03-01 10:00:00']);

        $this->actingAs($owner)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'manual'])->assertOk()->assertJsonPath('basis', 'manual');
        $this->actingAs($owner)->deleteJson(route('invoicing.hu.exchange-rate.revoke'))->assertOk()->assertJsonPath('basis', null);

        $this->assertSame(0, DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing_hu.exchange_rate.revoked')->where('tenant_id', $tenantId)->count());
        $this->actingAs($owner)->deleteJson(route('invoicing.hu.exchange-rate.revoke'))->assertUnprocessable();
    }

    public function test_members_without_the_permission_guests_and_tenants_without_the_flag_get_nothing(): void
    {
        [$tenantId, $manager] = $this->foreignTenant(role: SystemRole::Manager);
        $payload = ['basis' => 'manual'];

        $this->getJson(route('invoicing.hu.exchange-rate.show'))->assertNotFound();
        $this->actingAs($manager)->getJson(route('invoicing.hu.exchange-rate.show'))->assertForbidden();
        $this->actingAs($manager)->putJson(route('invoicing.hu.exchange-rate.declare'), $payload)->assertForbidden();
        $this->actingAs($manager)->deleteJson(route('invoicing.hu.exchange-rate.revoke'))->assertForbidden();

        [, $unflagged] = $this->foreignTenant(flag: false);
        $this->actingAs($unflagged)->getJson(route('invoicing.hu.exchange-rate.show'))->assertNotFound();
        $this->actingAs($unflagged)->putJson(route('invoicing.hu.exchange-rate.declare'), $payload)->assertNotFound();

        $this->assertSame(0, DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_non_hungarian_seller_is_refused_and_another_tenants_declaration_stays_invisible(): void
    {
        [, $foreign] = $this->navTenant(flag: false, country: 'DE');
        $this->enableFeature('invoicing-hu.foreign-currency', FeatureScope::platform());
        $this->actingAs($foreign)->putJson(route('invoicing.hu.exchange-rate.declare'), ['basis' => 'manual'])->assertForbidden();

        [$firstTenant, $first] = $this->foreignTenant();
        [, $second] = $this->foreignTenant();
        $this->declareBasis($firstTenant, 'manual');

        $this->actingAs($first)->getJson(route('invoicing.hu.exchange-rate.show'))->assertOk()->assertJsonPath('basis', 'manual');
        $this->actingAs($second)->getJson(route('invoicing.hu.exchange-rate.show'))->assertOk()->assertJsonPath('basis', null);
    }
}
