<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Mail\TwoFactorResetMail;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class MemberTwoFactorResetTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->tenant = Tenant::create(['name' => 'Reset Store']);
        $this->actAsTenant($this->tenant);
    }

    public function test_an_owner_can_reset_the_two_factor_of_a_member_who_lost_the_device(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $manager->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now(), 'two_factor_last_used_step' => 99])->save();

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $manager->id]))
            ->assertOk()
            ->assertJsonPath('reset', true);

        $manager->refresh();
        $this->assertNull($manager->two_factor_secret);
        $this->assertNull($manager->two_factor_recovery_codes);
        $this->assertNull($manager->two_factor_confirmed_at);
        $this->assertNull($manager->two_factor_last_used_step);
        $this->assertFalse($manager->hasEnabledTwoFactorAuthentication());

        $row = $this->auditRow('auth.two_factor.reset');
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame((string) $manager->id, $row['subject_id']);
        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', (string) $row['context']);
    }

    public function test_a_manager_may_reset_a_cashier_but_not_the_owner(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = User::factory()->withTwoFactor()->create();
        $this->joinTenant($this->tenant, $cashier, SystemRole::Cashier);

        $this->actingAs($manager)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $owner->id]))
            ->assertForbidden();

        $this->assertTrue($owner->fresh()->hasEnabledTwoFactorAuthentication());

        $this->actingAs($manager)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $cashier->id]))
            ->assertOk();

        $this->assertFalse($cashier->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_nobody_resets_their_own_two_factor_through_the_member_list(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $owner->id]))
            ->assertStatus(422);

        $this->assertTrue($owner->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_a_member_without_the_manage_permission_cannot_reset_anyone(): void
    {
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $accountant = User::factory()->withTwoFactor()->create();
        $this->joinTenant($this->tenant, $accountant, SystemRole::Accountant);

        $this->actingAs($cashier)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $accountant->id]))
            ->assertForbidden();

        $this->assertTrue($accountant->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertNoAuditRow('auth.two_factor.reset');
    }

    public function test_a_user_of_another_workspace_cannot_be_reset(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $outsider = $this->memberWithRole($foreign, SystemRole::Owner);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $outsider->id]))
            ->assertNotFound();

        $this->assertTrue($outsider->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_the_reset_needs_a_recent_password_confirmation(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $manager->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($owner)
            ->postJson(route('core.members.two-factor.reset', ['member' => $manager->id]))
            ->assertStatus(423);

        $this->assertTrue($manager->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_a_reset_member_whose_role_requires_two_factor_must_enrol_again(): void
    {
        config(['two-factor.required_roles' => ['manager']]);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $manager->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($manager->fresh() ?? $manager)->get(route('dashboard'))->assertOk();

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $manager->id]))
            ->assertOk();

        $this->actingAs($manager->fresh() ?? $manager)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_the_members_page_shows_who_has_two_factor_and_who_can_be_reset(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $manager->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($owner)
            ->get(route('core.members.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('members.0.id', $owner->id)
                ->where('members.0.two_factor_enabled', true)
                ->where('members.0.can_reset_two_factor', false)
                ->where('members.1.id', $manager->id)
                ->where('members.1.two_factor_enabled', true)
                ->where('members.1.can_reset_two_factor', true)
                ->where('members.2.id', $cashier->id)
                ->where('members.2.two_factor_enabled', false)
                ->where('members.2.can_reset_two_factor', false),
            );
    }

    public function test_a_member_who_belongs_to_another_workspace_can_only_recover_their_own_two_factor(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $other = Tenant::create(['name' => 'Second Store']);
        $cashier = User::factory()->withTwoFactor()->create();
        $this->joinTenant($this->tenant, $cashier, SystemRole::Cashier);
        $this->joinTenant($other, $cashier, SystemRole::Cashier);
        Mail::fake();

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $cashier->id]))
            ->assertForbidden();

        $this->assertTrue($cashier->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertNoAuditRow('auth.two_factor.reset');
        Mail::assertNothingSent();
        $this->actingAs($owner)
            ->get(route('core.members.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('members.1.id', $cashier->id)
                ->where('members.1.two_factor_enabled', true)
                ->where('members.1.can_reset_two_factor', false));
    }

    public function test_the_owner_of_another_workspace_cannot_have_their_two_factor_reset_from_here(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $other = Tenant::create(['name' => 'Second Store']);
        $victim = User::factory()->withTwoFactor()->create();
        $this->joinTenant($this->tenant, $victim, SystemRole::Cashier);
        $this->joinTenant($other, $victim, SystemRole::Owner);
        $other->users()->updateExistingPivot($victim->id, ['status' => TenantMembershipStatus::Suspended->value]);

        $this->actingAs($manager)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $victim->id]))
            ->assertForbidden();

        $this->assertTrue($victim->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_a_platform_administrator_cannot_have_their_two_factor_reset_by_a_workspace(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $admin = User::factory()->withTwoFactor()->create();
        $this->joinTenant($this->tenant, $admin, SystemRole::Cashier);
        config(['platform.admins' => [mb_strtolower($admin->email)]]);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $admin->id]))
            ->assertForbidden();

        $this->assertTrue($admin->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_a_member_with_a_suspended_membership_elsewhere_can_be_reset_and_is_told_by_email(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $other = Tenant::create(['name' => 'Second Store']);
        $cashier = User::factory()->withTwoFactor()->create();
        $this->joinTenant($this->tenant, $cashier, SystemRole::Cashier);
        $this->joinTenant($other, $cashier, SystemRole::Cashier);
        $other->users()->updateExistingPivot($cashier->id, ['status' => TenantMembershipStatus::Suspended->value]);
        Mail::fake();

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $cashier->id]))
            ->assertOk();

        $this->assertFalse($cashier->fresh()->hasEnabledTwoFactorAuthentication());
        Mail::assertSent(TwoFactorResetMail::class, static fn (TwoFactorResetMail $mail): bool => $mail->hasTo($cashier->email) && $mail->tenantName === 'Reset Store');
    }

    public function test_every_reset_is_announced_by_email_to_the_affected_member_only(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $manager->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();
        Mail::fake();

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.two-factor.reset', ['member' => $manager->id]))
            ->assertOk();

        Mail::assertSent(TwoFactorResetMail::class, 1);
        Mail::assertSent(TwoFactorResetMail::class, static fn (TwoFactorResetMail $mail): bool => $mail->hasTo($manager->email) && ! $mail->hasTo($owner->email));
    }
}
