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
use Illuminate\Validation\ValidationException;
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
            ->post(route('invitations.accept', ['token' => self::TOKEN]), ['terms_accepted' => true, 'privacy_accepted' => true])
            ->assertRedirect(route('dashboard'));

        $fresh = $invitee->fresh();
        $this->assertNotNull($fresh);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertNull($fresh->registration_expires_at);
    }

    public function test_an_existing_account_without_a_recorded_consent_must_accept_the_terms_to_join(): void
    {
        $invitee = User::factory()->create(['email' => 'existing@example.test']);
        $this->invite('existing@example.test');

        $this->actingAs($invitee)
            ->post(route('invitations.accept', ['token' => self::TOKEN]))
            ->assertSessionHasErrors(['terms_accepted', 'privacy_accepted']);

        $this->actingAs($invitee)
            ->post(route('invitations.accept', ['token' => self::TOKEN]), ['terms_accepted' => true])
            ->assertSessionHasErrors(['privacy_accepted']);

        $this->assertFalse(DB::table('core_tenant_user')->where('user_id', $invitee->id)->where('tenant_id', $this->tenant->id)->exists());
        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'existing@example.test')->value('accepted_at'));
        $this->assertNull($invitee->fresh()?->terms_accepted_at);
    }

    public function test_the_same_requirement_holds_on_the_json_endpoint(): void
    {
        $invitee = User::factory()->create(['email' => 'existing@example.test']);
        $this->invite('existing@example.test');

        $this->actingAs($invitee)
            ->postJson(route('invitations.accept', ['token' => self::TOKEN]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terms_accepted', 'privacy_accepted']);
    }

    public function test_an_existing_account_that_accepts_gets_the_current_legal_versions_recorded(): void
    {
        $invitee = User::factory()->create(['email' => 'existing@example.test']);
        $this->invite('existing@example.test');

        $this->actingAs($invitee)
            ->post(route('invitations.accept', ['token' => self::TOKEN]), ['terms_accepted' => true, 'privacy_accepted' => true])
            ->assertRedirect(route('dashboard'));

        $fresh = $invitee->fresh();
        $this->assertNotNull($fresh);
        $this->assertNotNull($fresh->terms_accepted_at);
        $this->assertNotNull($fresh->privacy_accepted_at);
        $this->assertSame(config('core_tenancy.legal.terms_version'), $fresh->terms_version);
        $this->assertSame(config('core_tenancy.legal.privacy_version'), $fresh->privacy_version);
        $this->assertTrue(DB::table('core_tenant_user')->where('user_id', $invitee->id)->where('tenant_id', $this->tenant->id)->exists());
    }

    public function test_an_account_that_already_accepted_the_current_versions_joins_without_accepting_again(): void
    {
        $acceptedAt = now()->subMonth();
        $invitee = User::factory()->create([
            'email' => 'existing@example.test',
            'terms_accepted_at' => $acceptedAt,
            'terms_version' => config('core_tenancy.legal.terms_version'),
            'privacy_accepted_at' => $acceptedAt,
            'privacy_version' => config('core_tenancy.legal.privacy_version'),
        ]);
        $this->invite('existing@example.test');

        $this->actingAs($invitee)
            ->post(route('invitations.accept', ['token' => self::TOKEN]))
            ->assertRedirect(route('dashboard'));

        $this->assertSame($acceptedAt->getTimestamp(), $invitee->fresh()?->terms_accepted_at?->getTimestamp());
    }

    public function test_the_accept_page_tells_whether_the_acceptance_is_still_required(): void
    {
        $invitee = User::factory()->create(['email' => 'existing@example.test']);
        $this->invite('existing@example.test');

        $this->actingAs($invitee)->get(route('invitations.show', ['token' => self::TOKEN]))
            ->assertInertia(fn (Assert $page) => $page->where('legalRequired', true));

        $invitee->forceFill([
            'terms_accepted_at' => now(),
            'terms_version' => config('core_tenancy.legal.terms_version'),
            'privacy_accepted_at' => now(),
            'privacy_version' => config('core_tenancy.legal.privacy_version'),
        ])->save();

        $this->actingAs($invitee->fresh() ?? $invitee)->get(route('invitations.show', ['token' => self::TOKEN]))
            ->assertInertia(fn (Assert $page) => $page->where('legalRequired', false));
    }

    public function test_the_service_refuses_a_new_user_whose_consent_was_not_collected(): void
    {
        $this->invite('direct@example.test');

        try {
            $this->app->make(TenantInvitationService::class)->accept(self::TOKEN, null, 'Direct User', 'a-long-password-123');
            $this->fail('A new user must not be created without the terms being accepted.');
        } catch (ValidationException $exception) {
            $this->assertEqualsCanonicalizing(['terms_accepted', 'privacy_accepted'], array_keys($exception->errors()));
        }

        $this->assertFalse(User::query()->where('email', 'direct@example.test')->exists());
    }

    public function test_a_unique_email_conflict_while_creating_the_account_is_a_client_error_not_a_server_error(): void
    {
        $this->invite('raced@example.test');

        User::creating(static function (User $user): void {
            if ($user->email === 'raced@example.test') {
                DB::table('users')->insert([
                    'name' => 'Won The Race',
                    'email' => 'raced@example.test',
                    'password' => 'x',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->post(route('invitations.accept', ['token' => self::TOKEN]), $this->consent([
            'name' => 'Lost The Race',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]))->assertUnauthorized();

        $this->assertFalse(DB::table('core_tenant_user')->where('tenant_id', $this->tenant->id)->where('user_id', '!=', $this->owner->id)->exists());
        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'raced@example.test')->value('accepted_at'));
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
