<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TwoFactorRequirement;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TwoFactorRequirementTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->tenant = Tenant::create(['name' => 'Required Store']);
    }

    public function test_by_default_only_the_owner_is_required_to_use_two_factor(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $this->actAsTenant($this->tenant);

        $this->assertSame([SystemRole::Owner], $this->app->make(TwoFactorRequirement::class)->requiredRoles());
        $this->actingAs($manager)->get(route('dashboard'))->assertOk();
    }

    public function test_the_configuration_can_extend_the_requirement_to_the_manager(): void
    {
        config(['two-factor.required_roles' => ['manager']]);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $this->actAsTenant($this->tenant);

        $this->assertSame([SystemRole::Owner, SystemRole::Manager], $this->app->make(TwoFactorRequirement::class)->requiredRoles());

        $this->actingAs($manager)->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->actingAs($manager)->getJson(route('core.members.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('dashboard'))->assertOk();
    }

    public function test_a_manager_with_two_factor_is_not_restricted_when_the_requirement_is_extended(): void
    {
        config(['two-factor.required_roles' => ['manager']]);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager, ['two_factor_secret' => null]);
        $manager->forceFill([
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->actAsTenant($this->tenant);

        $this->actingAs($manager->fresh() ?? $manager)->get(route('dashboard'))->assertOk();
    }

    public function test_the_owner_stays_required_whatever_the_configuration_says(): void
    {
        config(['two-factor.required_roles' => []]);

        $this->assertSame([SystemRole::Owner], $this->app->make(TwoFactorRequirement::class)->requiredRoles());

        config(['two-factor.required_roles' => ['cashier']]);
        $owner = User::factory()->create();
        $this->joinTenant($this->tenant, $owner, SystemRole::Owner);
        $this->actAsTenant($this->tenant);

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_unknown_and_blank_role_names_are_ignored_and_case_does_not_matter(): void
    {
        config(['two-factor.required_roles' => ['', 'superhero', ' Manager ', 'MANAGER']]);

        $this->assertSame([SystemRole::Owner, SystemRole::Manager], $this->app->make(TwoFactorRequirement::class)->requiredRoles());
    }

    public function test_nobody_is_required_without_a_selected_workspace(): void
    {
        $owner = User::factory()->create();

        $this->assertFalse($this->app->make(TwoFactorRequirement::class)->isRequiredFor($owner));
    }

    public function test_the_security_page_leads_a_required_user_straight_into_the_setup(): void
    {
        $owner = User::factory()->create();
        $this->joinTenant($this->tenant, $owner, SystemRole::Owner);
        $this->actAsTenant($this->tenant);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Security')
                ->where('twoFactorEnabled', false)
                ->where('twoFactorRequired', true)
                ->where('autoStartSetup', true)
                ->where('recoveryCodesRemaining', 0),
            );
    }

    public function test_the_security_page_starts_the_setup_for_an_optional_user_only_on_request(): void
    {
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $this->actAsTenant($this->tenant);

        $this->actingAs($cashier)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('twoFactorRequired', false)
                ->where('autoStartSetup', false),
            );

        $this->actingAs($cashier)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit', ['setup' => 1]))
            ->assertInertia(fn (Assert $page) => $page->where('autoStartSetup', true));
    }

    public function test_the_security_page_reports_the_remaining_recovery_codes_of_an_enrolled_user(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actAsTenant($this->tenant);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit', ['setup' => 1]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('twoFactorEnabled', true)
                ->where('autoStartSetup', false)
                ->where('recoveryCodesRemaining', 2),
            );
    }

    public function test_every_page_carries_the_two_factor_state_for_the_onboarding_banner(): void
    {
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $this->actAsTenant($this->tenant);

        $this->actingAs($cashier)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('twoFactor.enabled', false)
                ->where('twoFactor.required', false)
                ->where('twoFactor.setupUrl', '/app/settings/security?setup=1'),
            );

        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('twoFactor.enabled', true)
                ->where('twoFactor.required', true),
            );
    }

    public function test_guests_get_no_two_factor_state(): void
    {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('twoFactor', null));
    }
}
