<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OwnerTwoFactorTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->tenant = Tenant::create(['name' => 'Secure Store']);
    }

    public function test_an_owner_without_two_factor_only_reaches_the_two_factor_setup(): void
    {
        $owner = $this->ownerWithoutTwoFactor();
        $this->actAsTenant($this->tenant);

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->actingAs($owner)->get(route('profile.edit'))->assertRedirect(route('security.edit'));
        $this->actingAs($owner)
            ->getJson(route('core.members.index'))
            ->assertForbidden()
            ->assertJsonPath('message', __('core::roles.two_factor_required'));

        $this->actingAs($owner)->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->actingAs($owner)->get(route('password.confirm'))->assertOk();
        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk();
        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('two-factor.enable'))
            ->assertOk();
        $this->actingAs($owner)->post(route('logout'))->assertRedirect();
    }

    public function test_the_restriction_ends_once_two_factor_is_confirmed(): void
    {
        $owner = $this->ownerWithoutTwoFactor();
        $this->actAsTenant($this->tenant);

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('security.edit'));

        $owner->forceFill([
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['code-1'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($owner->fresh() ?? $owner)->get(route('dashboard'))->assertOk();
        $this->actingAs($owner->fresh() ?? $owner)->getJson(route('core.members.index'))->assertOk();
    }

    public function test_an_enabled_but_unconfirmed_secret_does_not_count(): void
    {
        $owner = $this->ownerWithoutTwoFactor();
        $owner->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => null])->save();
        $this->actAsTenant($this->tenant);

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_the_requirement_follows_the_owner_role_of_the_current_tenant(): void
    {
        $user = $this->ownerWithoutTwoFactor();
        $otherTenant = Tenant::create(['name' => 'Other Store']);
        $this->joinTenant($otherTenant, $user, SystemRole::Manager);

        $this->actAsTenant($otherTenant);
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->getJson(route('core.members.index'))->assertOk();

        $this->actAsTenant($this->tenant);
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_an_owner_whose_only_tenant_is_selected_automatically_is_restricted(): void
    {
        $owner = $this->ownerWithoutTwoFactor();
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_the_requirement_follows_the_selected_tenant_and_the_selection_stays_reachable(): void
    {
        $user = $this->ownerWithoutTwoFactor();
        $otherTenant = Tenant::create(['name' => 'Other Store']);
        $this->joinTenant($otherTenant, $user, SystemRole::Cashier);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('core.tenants.index'));
        $this->actingAs($user)->get(route('core.tenants.index'))->assertOk();

        $this->actingAs($user)->post(route('core.tenants.switch', ['tenant' => $otherTenant->id]))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();

        $this->actingAs($user)->post(route('core.tenants.switch', ['tenant' => $this->tenant->id]))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('security.edit'));
        $this->actingAs($user)->get(route('core.tenants.index'))->assertOk();

        $this->actingAs($user)->post(route('core.tenants.switch', ['tenant' => $otherTenant->id]))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_members_who_are_not_owners_need_no_two_factor(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $plainUser = User::factory()->create();
        $this->actAsTenant($this->tenant);

        $this->actingAs($manager)->get(route('dashboard'))->assertOk();
        $this->actingAs($plainUser)->get(route('profile.edit'))->assertOk();
    }

    public function test_a_demoted_owner_is_no_longer_restricted(): void
    {
        $owner = $this->ownerWithoutTwoFactor();
        $secondOwner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actAsTenant($this->tenant);

        $this->actingAs($secondOwner)
            ->putJson(route('core.members.role.update', ['member' => $owner->id]), ['role' => 'manager'])
            ->assertOk();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk();
    }

    public function test_the_login_lands_on_the_two_factor_setup(): void
    {
        $owner = $this->ownerWithoutTwoFactor();

        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    private function ownerWithoutTwoFactor(): User
    {
        $owner = User::factory()->create();
        $this->joinTenant($this->tenant, $owner, SystemRole::Owner);

        return $owner;
    }
}
