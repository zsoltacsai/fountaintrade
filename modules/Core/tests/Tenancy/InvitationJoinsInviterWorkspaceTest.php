<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Database\Seeders\PlanSeeder;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Tenancy\TenantInvitationService;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class InvitationJoinsInviterWorkspaceTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private const string TOKEN = 'joins-inviter-token';

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.invitations');
        $this->app->make(PlanSeeder::class)->run();

        $this->tenant = Tenant::create(['name' => 'Inviter Shop']);
        $this->owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->app->make(Entitlements::class)->assignPlanForTenant($this->tenant->id, PlanSlug::Premium);
    }

    public function test_a_new_invitee_joins_the_inviters_workspace_and_gets_no_workspace_or_plan_of_their_own(): void
    {
        $this->invite('newbie@example.test');

        $this->post(route('invitations.accept', ['token' => self::TOKEN]), $this->consent([
            'name' => 'New Cashier',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]))->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'newbie@example.test')->firstOrFail();

        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame([$this->tenant->id], DB::table('core_tenant_user')->where('user_id', $user->id)->pluck('tenant_id')->map(static fn (mixed $id): int => (int) $id)->all());
        $this->assertSame(1, DB::table('core_tenant_entitlements')->count());
        $this->assertSame(1, DB::table('core_tenant_entitlements')->where('tenant_id', $this->tenant->id)->count());
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->registration_expires_at);
    }

    public function test_the_new_invitee_s_consent_is_recorded_with_the_current_legal_versions(): void
    {
        $this->invite('newbie@example.test');

        $this->post(route('invitations.accept', ['token' => self::TOKEN]), $this->consent([
            'name' => 'New Cashier',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]))->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'newbie@example.test')->firstOrFail();

        $this->assertNotNull($user->terms_accepted_at);
        $this->assertNotNull($user->privacy_accepted_at);
        $this->assertSame(config('core_tenancy.legal.terms_version'), $user->terms_version);
        $this->assertSame(config('core_tenancy.legal.privacy_version'), $user->privacy_version);
    }

    public function test_a_new_invitee_must_accept_the_terms_and_the_privacy_notice(): void
    {
        $this->invite('newbie@example.test');

        $this->post(route('invitations.accept', ['token' => self::TOKEN]), [
            'name' => 'New Cashier',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertSessionHasErrors(['terms_accepted', 'privacy_accepted']);

        $this->post(route('invitations.accept', ['token' => self::TOKEN]), [
            'name' => 'New Cashier',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'terms_accepted' => true,
        ])->assertSessionHasErrors(['privacy_accepted'])->assertSessionDoesntHaveErrors(['terms_accepted']);

        $this->assertFalse(User::query()->where('email', 'newbie@example.test')->exists());
        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'newbie@example.test')->value('accepted_at'));
    }

    public function test_the_accept_page_hands_over_the_legal_versions(): void
    {
        $this->invite('newbie@example.test');

        $this->get(route('invitations.show', ['token' => self::TOKEN]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/AcceptInvitation')
                ->where('tenantName', 'Inviter Shop')
                ->where('legalVersions.terms', config('core_tenancy.legal.terms_version'))
                ->where('legalVersions.privacy', config('core_tenancy.legal.privacy_version')));
    }

    public function test_an_unverified_account_that_accepts_an_invitation_is_no_longer_due_for_removal(): void
    {
        $invitee = User::factory()->unverified()->create(['email' => 'pending@example.test']);
        $invitee->forceFill(['registration_expires_at' => now()->addHour()])->save();
        $this->invite('pending@example.test');

        $this->actingAs($invitee)
            ->post(route('invitations.accept', ['token' => self::TOKEN]))
            ->assertRedirect(route('dashboard'));

        $fresh = $invitee->fresh();
        $this->assertNotNull($fresh);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertNull($fresh->registration_expires_at);
    }

    public function test_the_service_keeps_the_consent_empty_when_the_caller_did_not_collect_it(): void
    {
        $this->invite('direct@example.test');

        $user = $this->app->make(TenantInvitationService::class)->accept(self::TOKEN, null, 'Direct User', 'a-long-password-123');

        $this->assertNull($user->terms_accepted_at);
        $this->assertNull($user->privacy_accepted_at);
    }

    private function invite(string $email): void
    {
        $this->app->make(ManagesTenantContext::class)->runAs($this->tenant->id, fn () => TenantInvitation::create([
            'email' => $email,
            'role' => 'cashier',
            'token_hash' => TenantInvitation::hashToken(self::TOKEN),
            'invited_by' => $this->owner->id,
            'expires_at' => now()->addDay(),
        ]));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function consent(array $payload): array
    {
        return [...$payload, 'terms_accepted' => true, 'privacy_accepted' => true];
    }
}
