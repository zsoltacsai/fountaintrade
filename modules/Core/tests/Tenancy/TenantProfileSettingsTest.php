<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tenancy\TenantProfileService;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TenantProfileSettingsTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $selectionKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.tenant-settings');
        $this->tenant = Tenant::create(['name' => 'Profile Store']);
        $this->profile($this->tenant, 'Europe/Budapest');
        $this->selectionKey = $this->actAsTenant($this->tenant);
    }

    public function test_the_settings_page_carries_the_tenant_the_profile_and_the_options(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/TenantSettings')
                ->where('tenant.name', 'Profile Store')
                ->where('profile.timezone', 'Europe/Budapest')
                ->where('profile.contact_email', 'contact@example.test')
                ->where('canManage', true)
                ->where('paymentMethods', ['transfer', 'cash', 'card'])
                ->where('timezones', fn (mixed $zones): bool => $zones instanceof Collection && $zones->contains('Europe/Budapest') && $zones->contains('America/New_York'))
                ->where('locales', fn (mixed $locales): bool => $locales instanceof Collection && $locales->pluck('code')->all() === ['en', 'hu']));
    }

    public function test_the_json_show_contract_is_unchanged(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->getJson(route('core.tenant-settings.show'))
            ->assertOk()
            ->assertJsonPath('tenant.name', 'Profile Store')
            ->assertJsonMissingPath('profile');
    }

    public function test_a_manager_may_view_but_not_change_the_profile(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

        $this->actingAs($manager)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload())
            ->assertForbidden();

        $this->assertSame('Europe/Budapest', $this->storedTimezone($this->tenant));
        $this->assertNoAuditRow('tenant.profile.updated');
    }

    public function test_a_cashier_can_neither_view_nor_change_the_profile(): void
    {
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($cashier)->get(route('core.tenant-settings.show'))->assertForbidden();
        $this->actingAs($cashier)->patchJson(route('core.tenant-settings.profile.update'), $this->payload())->assertForbidden();
    }

    public function test_the_profile_routes_are_hidden_while_the_flag_is_off(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.tenant-settings');

        $this->actingAs($owner)->patchJson(route('core.tenant-settings.profile.update'), $this->payload())->assertNotFound();
    }

    public function test_an_owner_changes_the_timezone_and_the_contract_follows_it(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload(['timezone' => 'America/New_York']))
            ->assertOk()
            ->assertJsonPath('profile.timezone', 'America/New_York');

        $this->assertSame('America/New_York', $this->storedTimezone($this->tenant));
        $this->assertSame('America/New_York', $this->app->make(TenantTimezone::class)->forTenant($this->tenant->id));
        $this->assertSame('America/New_York', $this->app->make(TenantTimezone::class)->current());
    }

    #[DataProvider('invalidTimezones')]
    public function test_an_invalid_timezone_is_rejected_and_nothing_changes(string $timezone): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload(['timezone' => $timezone]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timezone');

        $this->assertSame('Europe/Budapest', $this->storedTimezone($this->tenant));
        $this->assertNoAuditRow('tenant.profile.updated');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTimezones(): array
    {
        return [
            'unknown zone' => ['Mars/Olympus_Mons'],
            'wrong case' => ['europe/budapest'],
            'fixed offset' => ['+02:00'],
            'abbreviation offset' => ['GMT+2'],
            'garbage' => ['not a zone'],
        ];
    }

    public function test_the_profile_validates_the_other_fields(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload([
                'contact_email' => 'not-an-email',
                'default_payment_method' => 'crypto',
                'default_payment_terms_days' => 1000,
                'contact_name' => '',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_email', 'default_payment_method', 'default_payment_terms_days', 'contact_name']);
    }

    public function test_the_change_is_audited_with_field_names_and_the_timezone_but_no_personal_values(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload([
                'timezone' => 'Europe/Berlin',
                'contact_email' => 'new-contact@example.test',
                'contact_phone' => '+36 30 123 4567',
            ]))
            ->assertOk();

        $row = $this->auditRow('tenant.profile.updated');
        $context = $this->auditContext($row);

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame('tenant_profile', $row['subject_type']);
        $this->assertSame(['contact_email', 'contact_phone', 'timezone'], $context['changed_fields']);
        $this->assertSame('Europe/Budapest', $context['previous_timezone']);
        $this->assertSame('Europe/Berlin', $context['timezone']);

        $stored = (string) json_encode($row);
        $this->assertStringNotContainsString('new-contact@example.test', $stored);
        $this->assertStringNotContainsString('contact@example.test', $stored);
        $this->assertStringNotContainsString('123 4567', $stored);
    }

    public function test_an_unchanged_save_writes_no_audit_row(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload())
            ->assertOk();

        $this->assertNoAuditRow('tenant.profile.updated');
    }

    public function test_a_change_without_a_timezone_edit_leaves_the_timezone_out_of_the_audit_context(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload(['default_payment_terms_days' => 14]))
            ->assertOk();

        $context = $this->auditContext($this->auditRow('tenant.profile.updated'));

        $this->assertSame(['default_payment_terms_days'], $context['changed_fields']);
        $this->assertArrayNotHasKey('timezone', $context);
    }

    public function test_the_page_save_redirects_back(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->withHeaders(['X-Inertia' => 'true', 'X-Tenant-Selection' => $this->selectionKey])
            ->patch(route('core.tenant-settings.profile.update'), $this->payload(['short_name' => 'Shop']))
            ->assertRedirect();

        $this->assertSame('Shop', DB::table('core_tenant_profiles')->where('tenant_id', $this->tenant->id)->value('short_name'));
    }

    public function test_the_page_save_of_name_and_locale_redirects_back_and_is_still_audited(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->withHeaders(['X-Inertia' => 'true', 'X-Tenant-Selection' => $this->selectionKey])
            ->patch(route('core.tenant-settings.update'), ['name' => 'Renamed Store', 'locale' => 'hu'])
            ->assertRedirect();

        $this->assertSame('Renamed Store', Tenant::query()->findOrFail($this->tenant->id)->name);
        $this->auditRow('tenant.settings.updated');
    }

    public function test_a_tenant_without_a_profile_shows_an_empty_state_and_cannot_save(): void
    {
        $bare = Tenant::create(['name' => 'Bare Store']);
        $owner = $this->memberWithRole($bare, SystemRole::Owner);
        $this->actAsTenant($bare);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page->where('profile', null));

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload())
            ->assertNotFound();
    }

    public function test_the_profile_of_another_tenant_is_never_read_or_changed(): void
    {
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->profile($foreign, 'Asia/Tokyo');
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page->where('profile.timezone', 'Europe/Budapest'));

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload(['timezone' => 'America/Chicago']))
            ->assertOk();

        $this->assertSame('Asia/Tokyo', $this->storedTimezone($foreign));
        $this->assertSame('America/Chicago', $this->storedTimezone($this->tenant));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.profile.updated')->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'tenant.profile.updated')->where('tenant_id', $foreign->id)->count());
    }

    public function test_an_owner_of_another_tenant_cannot_change_this_profile(): void
    {
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->profile($foreign, 'Asia/Tokyo');
        $foreignOwner = $this->memberWithRole($foreign, SystemRole::Owner);
        $this->actAsTenant($foreign);

        $this->actingAs($foreignOwner)
            ->patchJson(route('core.tenant-settings.profile.update'), $this->payload(['timezone' => 'America/Chicago']))
            ->assertOk();

        $this->assertSame('Europe/Budapest', $this->storedTimezone($this->tenant));
        $this->assertSame('America/Chicago', $this->storedTimezone($foreign));
    }

    public function test_the_service_needs_a_tenant_context(): void
    {
        $owner = User::factory()->create();
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $this->app->make(TenantProfileService::class)->update($owner, ['timezone' => 'Europe/Berlin']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'short_name' => null,
            'contact_name' => 'Owner',
            'contact_email' => 'contact@example.test',
            'contact_phone' => null,
            'invoice_notification_email' => 'invoices@example.test',
            'default_payment_method' => 'transfer',
            'default_payment_terms_days' => 8,
            'timezone' => 'Europe/Budapest',
            ...$overrides,
        ];
    }

    private function storedTimezone(Tenant $tenant): string
    {
        return (string) DB::table('core_tenant_profiles')->where('tenant_id', $tenant->id)->value('timezone');
    }

    private function profile(Tenant $tenant, string $timezone): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'kft',
            'legal_name' => 'Test Kft.',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner',
            'contact_email' => 'contact@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => $timezone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
