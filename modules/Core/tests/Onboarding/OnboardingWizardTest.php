<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Onboarding;

use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class OnboardingWizardTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCountries();
        $this->enableFeature('core.onboarding');
        $this->enableFeature('core.default-country');
        $this->tenant = Tenant::create(['name' => 'Wizard Store', 'country_code' => 'HU']);
        $this->profile($this->tenant);
        $this->actAsTenant($this->tenant);
    }

    public function test_the_routes_are_hidden_while_the_flag_is_off(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.onboarding');

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))->assertNotFound();
        $this->actingAs($owner)->postJson(route('core.onboarding.apply', ['step' => 'company']), [])->assertNotFound();
        $this->actingAs($owner)->postJson(route('core.onboarding.skip', ['step' => 'company']))->assertNotFound();
        $this->actingAs($owner)->postJson(route('core.onboarding.dismiss'))->assertNotFound();
    }

    public function test_the_overview_lists_the_core_steps_as_pending_in_order(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))
            ->assertOk()
            ->assertJsonPath('dismissed', false)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('done', 0)
            ->assertJsonPath('steps.0.key', 'company')
            ->assertJsonPath('steps.0.status', 'pending')
            ->assertJsonPath('steps.0.can_apply', true)
            ->assertJsonPath('steps.0.current.contact_email', 'contact@example.test')
            ->assertJsonPath('steps.1.key', 'region')
            ->assertJsonPath('steps.1.current.timezone', 'Europe/Budapest')
            ->assertJsonPath('steps.1.current.company_country', 'HU');
    }

    public function test_an_owner_completes_the_company_step_through_the_profile_service(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'company']), [
                'contact_name' => 'New Contact',
                'default_payment_terms_days' => 15,
            ])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed')
            ->assertJsonPath('step.current.contact_name', 'New Contact')
            ->assertJsonPath('step.current.default_payment_terms_days', 15)
            ->assertJsonPath('step.current.contact_email', 'contact@example.test');

        $this->assertSame('New Contact', DB::table('core_tenant_profiles')->where('tenant_id', $this->tenant->id)->value('contact_name'));
        $this->assertSame(['step' => 'company'], $this->auditContext($this->auditRow('onboarding.step.completed')));

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))
            ->assertJsonPath('done', 1)
            ->assertJsonPath('steps.0.status', 'completed');
    }

    public function test_the_region_step_sets_the_timezone_and_the_default_country(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'region']), [
                'timezone' => 'Europe/Vienna',
                'default_country' => 'at',
            ])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed')
            ->assertJsonPath('step.current.timezone', 'Europe/Vienna')
            ->assertJsonPath('step.current.default_country', 'AT');
    }

    public function test_an_invalid_value_is_rejected_and_the_step_stays_pending(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'company']), ['contact_email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_email');

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'region']), ['timezone' => 'Mars/Olympus_Mons'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timezone');

        $this->assertSame(0, DB::table('core_onboarding_steps')->count());
        $this->assertSame('contact@example.test', DB::table('core_tenant_profiles')->where('tenant_id', $this->tenant->id)->value('contact_email'));
        $this->assertNoAuditRow('onboarding.step.completed');
    }

    public function test_a_step_can_be_skipped_without_changing_anything_and_applied_later(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.skip', ['step' => 'company']))
            ->assertOk()
            ->assertJsonPath('step.status', 'skipped');

        $this->assertSame('Owner', DB::table('core_tenant_profiles')->where('tenant_id', $this->tenant->id)->value('contact_name'));
        $this->assertSame(['step' => 'company'], $this->auditContext($this->auditRow('onboarding.step.skipped')));

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'company']), ['contact_name' => 'Later'])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed');

        $this->assertSame(1, DB::table('core_onboarding_steps')->where('step', 'company')->count());
    }

    public function test_the_wizard_can_be_dismissed_and_reopened(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->postJson(route('core.onboarding.dismiss'))
            ->assertOk()
            ->assertJsonPath('dismissed', true)
            ->assertJsonPath('total', 2);

        $this->actingAs($owner)->deleteJson(route('core.onboarding.restore'))
            ->assertOk()
            ->assertJsonPath('dismissed', false);

        $this->auditRow('onboarding.dismissed');
        $this->auditRow('onboarding.restored');
    }

    public function test_an_unknown_step_is_not_found(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->postJson(route('core.onboarding.apply', ['step' => 'nope']), [])->assertNotFound();
        $this->actingAs($owner)->postJson(route('core.onboarding.skip', ['step' => 'nope']))->assertNotFound();
    }

    public function test_a_viewer_reads_the_overview_but_cannot_change_anything(): void
    {
        $viewer = $this->memberWithRole($this->tenant, SystemRole::Accountant);

        $this->actingAs($viewer)->getJson(route('core.onboarding.index'))->assertOk();
        $this->actingAs($viewer)->postJson(route('core.onboarding.apply', ['step' => 'company']), ['contact_name' => 'X'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('core.onboarding.skip', ['step' => 'company']))->assertForbidden();
        $this->actingAs($viewer)->postJson(route('core.onboarding.dismiss'))->assertForbidden();

        $this->assertSame(0, DB::table('core_onboarding_steps')->count());
    }

    public function test_a_member_without_the_settings_permission_gets_nothing(): void
    {
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($cashier)->getJson(route('core.onboarding.index'))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('core.onboarding.skip', ['step' => 'company']))->assertForbidden();
    }

    public function test_the_progress_of_one_tenant_is_not_visible_or_writable_in_another(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actingAs($owner)->postJson(route('core.onboarding.skip', ['step' => 'company']))->assertOk();
        $this->actingAs($owner)->postJson(route('core.onboarding.dismiss'))->assertOk();

        $other = Tenant::create(['name' => 'Other Store', 'country_code' => 'HU']);
        $this->profile($other);
        $otherOwner = $this->memberWithRole($other, SystemRole::Owner);
        $this->actAsTenant($other);

        $this->actingAs($otherOwner)->getJson(route('core.onboarding.index'))
            ->assertOk()
            ->assertJsonPath('dismissed', false)
            ->assertJsonPath('done', 0)
            ->assertJsonPath('steps.0.status', 'pending');

        $this->actingAs($otherOwner)
            ->postJson(route('core.onboarding.apply', ['step' => 'company']), ['contact_name' => 'Other Contact'])
            ->assertOk();

        $this->assertSame('Owner', DB::table('core_tenant_profiles')->where('tenant_id', $this->tenant->id)->value('contact_name'));
        $this->assertSame(1, DB::table('core_onboarding_steps')->where('tenant_id', $this->tenant->id)->where('step', 'company')->count());
        $this->assertSame('completed', DB::table('core_onboarding_steps')->where('tenant_id', $other->id)->where('step', 'company')->value('status'));
    }

    public function test_a_step_contributed_by_a_module_is_offered_only_when_its_flag_is_on_and_only_managers_of_the_wizard_apply_it(): void
    {
        $fake = new FakeOnboardingStep(key: 'fake', feature: 'core.privacy-requests');
        $this->app->instance(FakeOnboardingStep::class, $fake);
        $this->app->tag([FakeOnboardingStep::class], OnboardingStep::TAG);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))->assertJsonPath('total', 2);
        $this->actingAs($owner)->postJson(route('core.onboarding.apply', ['step' => 'fake']), ['note' => 'x'])->assertNotFound();

        $this->enableFeature('core.privacy-requests');

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))
            ->assertJsonPath('total', 3)
            ->assertJsonPath('steps.0.key', 'fake');

        $this->actingAs($manager)->getJson(route('core.onboarding.index'))->assertJsonPath('steps.0.can_apply', false);
        $this->actingAs($manager)->postJson(route('core.onboarding.apply', ['step' => 'fake']), ['note' => 'x'])->assertForbidden();
        $this->assertSame([], $fake->applied);

        $this->actingAs($owner)->postJson(route('core.onboarding.apply', ['step' => 'fake']), ['note' => 'x', 'extra' => 'dropped'])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed');
        $this->assertSame([['note' => 'x']], $fake->applied);
    }

    public function test_a_step_needing_a_permission_the_member_lacks_can_be_neither_applied_nor_skipped(): void
    {
        $fake = new FakeOnboardingStep(key: 'fake', permission: 'core.roles.view');
        $this->app->instance(FakeOnboardingStep::class, $fake);
        $this->app->tag([FakeOnboardingStep::class], OnboardingStep::TAG);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->enableFeature('core.members');
        $this->grantCustomRoles($this->tenant);
        $role = $this->app->make(CustomRoleService::class)->create($owner, 'Settings admin', ['core.settings.manage', 'core.settings.view']);
        $admin = $this->memberWithRole($this->tenant, $role->name);

        $this->actingAs($admin)->getJson(route('core.onboarding.index'))
            ->assertOk()
            ->assertJsonPath('steps.0.key', 'fake')
            ->assertJsonPath('steps.0.can_apply', false);
        $this->actingAs($admin)->postJson(route('core.onboarding.apply', ['step' => 'fake']), ['note' => 'x'])->assertForbidden();
        $this->actingAs($admin)->postJson(route('core.onboarding.skip', ['step' => 'fake']))->assertForbidden();

        $this->assertSame([], $fake->applied);
        $this->assertSame(0, DB::table('core_onboarding_steps')->where('tenant_id', $this->tenant->id)->where('step', 'fake')->count());
        $this->actingAs($admin)->postJson(route('core.onboarding.skip', ['step' => 'company']))->assertOk();
    }

    public function test_a_member_who_may_view_but_not_manage_the_wizard_sees_every_step_as_not_applicable(): void
    {
        $fake = new FakeOnboardingStep(key: 'fake', permission: 'core.settings.view');
        $this->app->instance(FakeOnboardingStep::class, $fake);
        $this->app->tag([FakeOnboardingStep::class], OnboardingStep::TAG);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))
            ->assertOk()
            ->assertJsonPath('can_manage', true)
            ->assertJsonPath('steps.0.can_apply', true);

        $this->actingAs($manager)->getJson(route('core.onboarding.index'))
            ->assertOk()
            ->assertJsonPath('can_manage', false)
            ->assertJsonPath('steps.0.key', 'fake')
            ->assertJsonPath('steps.0.can_apply', false);
        $this->assertSame([], $fake->applied);
    }

    public function test_skipping_a_completed_step_changes_nothing(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'company']), ['contact_name' => 'Owner'])
            ->assertOk();

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.skip', ['step' => 'company']))
            ->assertOk()
            ->assertJsonPath('step.status', 'completed');

        $this->assertSame('completed', DB::table('core_onboarding_steps')->where('tenant_id', $this->tenant->id)->where('step', 'company')->value('status'));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'onboarding.step.skipped')->count());
    }

    public function test_an_irrelevant_step_is_not_offered(): void
    {
        $this->app->instance(FakeOnboardingStep::class, new FakeOnboardingStep(relevant: false));
        $this->app->tag([FakeOnboardingStep::class], OnboardingStep::TAG);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))->assertJsonPath('total', 2);
    }

    public function test_a_handled_step_stays_listed_after_it_stops_being_relevant(): void
    {
        $fake = new FakeOnboardingStep(key: 'fake');
        $this->app->instance(FakeOnboardingStep::class, $fake);
        $this->app->tag([FakeOnboardingStep::class], OnboardingStep::TAG);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->postJson(route('core.onboarding.apply', ['step' => 'fake']), ['note' => 'x'])->assertOk();
        $fake->relevant = false;

        $this->actingAs($owner)->getJson(route('core.onboarding.index'))
            ->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('done', 1)
            ->assertJsonPath('steps.0.key', 'fake')
            ->assertJsonPath('steps.0.status', 'completed');
        $this->actingAs($owner)->postJson(route('core.onboarding.skip', ['step' => 'region']))->assertOk();
        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect();
        $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('onboarding.total', 3)
            ->where('onboarding.remaining', 1),
        );
    }

    public function test_a_browser_visit_renders_the_setup_page_with_the_overview(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.onboarding.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('core/Onboarding')
                ->where('overview.dismissed', false)
                ->where('overview.total', 2)
                ->where('overview.steps.0.key', 'company')
                ->where('overview.steps.1.key', 'region'),
            );
    }

    public function test_a_browser_submission_saves_the_step_and_goes_back_while_an_invalid_one_returns_the_errors(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $page = route('core.onboarding.index');

        $this->actingAs($owner)->from($page)
            ->post(route('core.onboarding.apply', ['step' => 'company']), ['contact_name' => 'Browser Contact'])
            ->assertRedirect($page);
        $this->assertSame('Browser Contact', DB::table('core_tenant_profiles')->where('tenant_id', $this->tenant->id)->value('contact_name'));

        $this->actingAs($owner)->from($page)
            ->post(route('core.onboarding.apply', ['step' => 'company']), ['contact_email' => 'not-an-email'])
            ->assertRedirect($page)
            ->assertSessionHasErrors('contact_email');

        $this->actingAs($owner)->from($page)
            ->post(route('core.onboarding.skip', ['step' => 'region']))
            ->assertRedirect($page);
        $this->assertSame('skipped', DB::table('core_onboarding_steps')->where('tenant_id', $this->tenant->id)->where('step', 'region')->value('status'));
    }

    public function test_dismissing_from_the_browser_goes_to_the_dashboard_and_reopening_returns_to_the_wizard(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->post(route('core.onboarding.dismiss'))->assertRedirect(route('dashboard'));
        $this->actingAs($owner)->delete(route('core.onboarding.restore'))->assertRedirect(route('core.onboarding.index'));
        $this->assertSame(0, DB::table('core_onboarding_steps')->where('tenant_id', $this->tenant->id)->where('step', '_wizard')->count());
    }

    public function test_the_owner_is_sent_to_the_wizard_once_on_the_first_dashboard_visit(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('core.onboarding.index'));

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Dashboard')
                ->where('onboarding.total', 2)
                ->where('onboarding.done', 0)
                ->where('onboarding.remaining', 2)
                ->where('onboarding.can_manage', true),
            );
        $this->assertSame(1, DB::table('core_onboarding_steps')->where('tenant_id', $this->tenant->id)->where('step', '_offered')->count());
    }

    public function test_the_dashboard_card_follows_the_progress_and_disappears_when_done_or_dismissed(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect();

        $this->actingAs($owner)->postJson(route('core.onboarding.skip', ['step' => 'company']))->assertOk();
        $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('onboarding.done', 1)
            ->where('onboarding.remaining', 1),
        );

        $this->actingAs($owner)->postJson(route('core.onboarding.skip', ['step' => 'region']))->assertOk();
        $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('onboarding', null),
        );

        $this->actingAs($owner)->deleteJson(route('core.onboarding.restore'))->assertOk();
        $this->actingAs($owner)->postJson(route('core.onboarding.dismiss'))->assertOk();
        $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('onboarding', null),
        );
    }

    public function test_the_first_visit_offer_is_neither_made_nor_used_up_for_members_who_cannot_manage_it(): void
    {
        $accountant = $this->memberWithRole($this->tenant, SystemRole::Accountant);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($accountant)->get(route('dashboard'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('onboarding.can_manage', false),
        );
        $this->actingAs($cashier)->get(route('dashboard'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('onboarding', null),
        );
        $this->assertSame(0, DB::table('core_onboarding_steps')->where('step', '_offered')->count());
    }

    public function test_the_dashboard_offers_nothing_while_the_flag_is_off(): void
    {
        $this->disableFeature('core.onboarding');
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('onboarding', null),
        );
        $this->assertSame(0, DB::table('core_onboarding_steps')->count());
    }

    public function test_the_first_visit_offer_of_one_tenant_does_not_use_up_the_offer_of_another(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('core.onboarding.index'));

        $other = Tenant::create(['name' => 'Other Store', 'country_code' => 'HU']);
        $this->profile($other);
        $otherOwner = $this->memberWithRole($other, SystemRole::Owner);
        $this->actAsTenant($other);

        $this->actingAs($otherOwner)->get(route('dashboard'))->assertRedirect(route('core.onboarding.index'));
        $this->assertSame(1, DB::table('core_onboarding_steps')->where('tenant_id', $other->id)->where('step', '_offered')->count());
    }

    private function profile(Tenant $tenant): void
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
            'timezone' => 'Europe/Budapest',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedCountries(): void
    {
        foreach ([
            ['HU', 'Magyarország', 'Hungary', 'HUF', 'hu', 'Europe/Budapest'],
            ['AT', 'Ausztria', 'Austria', 'EUR', 'de', 'Europe/Vienna'],
        ] as [$code, $nameHu, $nameEn, $currency, $locale, $timezone]) {
            DB::table('core_countries')->insertOrIgnore([
                'code' => $code,
                'name_hu' => $nameHu,
                'name_en' => $nameEn,
                'default_currency' => $currency,
                'default_locale' => $locale,
                'default_timezone' => $timezone,
                'capability_level' => 'full',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
