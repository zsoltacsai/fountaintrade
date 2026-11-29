<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use App\Models\User;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Events\TenantInvitationAccepted;
use FountainTrade\Core\Events\TenantInvitationCreated;
use FountainTrade\Core\Events\TenantInvitationRevoked;
use FountainTrade\Core\Mail\TenantInvitationMail;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Models\TenantUser;
use FountainTrade\Core\Tenancy\TenantInvitationService;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TenantInvitationTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.invitations');
    }

    public function test_core_tenant_invitations_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('core_tenant_invitations'));
        $this->assertTrue(Schema::hasColumns('core_tenant_invitations', [
            'id',
            'tenant_id',
            'email',
            'role',
            'token_hash',
            'invited_by',
            'expires_at',
            'accepted_at',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_invitation_creation_sends_mail_hashes_token_and_never_exposes_raw_token_or_hash(): void
    {
        Mail::fake();
        Event::fake([TenantInvitationCreated::class]);

        $tenant = Tenant::create(['name' => 'Acme Bolt']);
        $owner = $this->createMember($tenant);

        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $response = $this->actingAs($owner)->postJson(route('core.invitations.store'), [
            'email' => 'Colleague@Example.test',
            'role' => 'cashier',
        ]);

        $response->assertCreated()
            ->assertJsonPath('invitation.email', 'colleague@example.test')
            ->assertJsonPath('invitation.role', 'cashier')
            ->assertJsonMissingPath('invitation.token_hash')
            ->assertJsonMissingPath('invitation.token');

        $rawToken = $this->extractTokenFromSentMail('colleague@example.test');

        $invitation = TenantInvitation::query()->where('email', 'colleague@example.test')->firstOrFail();
        $this->assertSame(hash('sha256', $rawToken), $invitation->token_hash);
        $this->assertNotSame($rawToken, $invitation->token_hash);
        $this->assertSame(64, strlen($invitation->token_hash));
        $this->assertArrayNotHasKey('token_hash', $invitation->toArray());
        $this->assertStringNotContainsString($rawToken, (string) DB::table('core_tenant_invitations')->where('id', $invitation->id)->value('token_hash'));
        $this->assertSame(0, DB::table('jobs')->count());

        Event::assertDispatched(TenantInvitationCreated::class, static fn (TenantInvitationCreated $event): bool => $event->invitationId === $invitation->id
            && $event->tenantId === $tenant->id
            && $event->invitedBy === $owner->id
            && $event->role === 'cashier');
    }

    public function test_new_user_can_accept_invitation_via_registration_and_token_is_single_use(): void
    {
        Mail::fake();
        Event::fake([TenantInvitationAccepted::class]);

        $tenant = Tenant::create(['name' => 'Invited Store']);
        $owner = $this->createMember($tenant);

        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), [
                'email' => 'newbie@example.test',
                'role' => 'manager',
            ])
            ->assertCreated();

        $rawToken = $this->extractTokenFromSentMail('newbie@example.test');
        $this->app->make(ManagesTenantContext::class)->clear();
        $this->app['auth']->forgetGuards();

        $this->get(route('invitations.show', ['token' => $rawToken]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/AcceptInvitation')
                ->where('email', 'newbie@example.test')
                ->where('role', 'manager')
                ->where('tenantName', 'Invited Store')
                ->where('userExists', false)
                ->where('isAuthenticated', false));

        $this->post(route('invitations.accept', ['token' => $rawToken]), [
            'name' => 'New Manager',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertRedirect(route('dashboard'));

        $newUser = User::query()->where('email', 'newbie@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($newUser);
        $this->assertNotNull($newUser->email_verified_at);

        /** @var TenantUser $membership */
        $membership = TenantUser::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $newUser->id)
            ->firstOrFail();

        $this->assertSame(TenantMembershipStatus::Active, $membership->status);
        $this->assertNotNull($membership->joined_at);
        $this->assertSame(['manager'], $this->app->make(ManagesTenantContext::class)->runAs(
            $tenant->id,
            fn (): array => $this->app->make(TenantPermissions::class)->rolesFor($newUser),
        ));

        $invitation = TenantInvitation::withoutTenantScope()->where('email', 'newbie@example.test')->firstOrFail();
        $this->assertNotNull($invitation->accepted_at);

        Event::assertDispatched(TenantInvitationAccepted::class, static fn (TenantInvitationAccepted $event): bool => $event->invitationId === $invitation->id
            && $event->tenantId === $tenant->id
            && $event->userId === $newUser->id);

        $this->post(route('invitations.accept', ['token' => $rawToken]), [
            'name' => 'Replay Attempt',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertStatus(410);

        $this->get(route('invitations.show', ['token' => $rawToken]))->assertStatus(410);
    }

    public function test_existing_user_can_accept_invitation_to_join_a_second_tenant(): void
    {
        Mail::fake();

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $accountant = $this->createMember($tenantA, 'accountant@example.test', SystemRole::Accountant);
        $ownerB = $this->createMember($tenantB, 'ownerb@example.test');

        $this->app->make(ManagesTenantContext::class)->set($tenantB->id);

        $this->actingAs($ownerB)
            ->postJson(route('core.invitations.store'), [
                'email' => 'accountant@example.test',
                'role' => 'accountant',
            ])
            ->assertCreated();

        $rawToken = $this->extractTokenFromSentMail('accountant@example.test');
        $this->app->make(ManagesTenantContext::class)->clear();
        $this->app['auth']->forgetGuards();

        $this->postJson(route('invitations.accept', ['token' => $rawToken]))
            ->assertUnauthorized();

        $this->post(route('invitations.accept', ['token' => $rawToken]))
            ->assertRedirect(route('login'));

        $otherUser = User::factory()->create(['email' => 'intruder@example.test']);
        $this->actingAs($otherUser)
            ->postJson(route('invitations.accept', ['token' => $rawToken]))
            ->assertForbidden();

        $this->actingAs($accountant)
            ->post(route('invitations.accept', ['token' => $rawToken]))
            ->assertRedirect(route('dashboard'));

        $this->assertSame(
            ['Tenant A', 'Tenant B'],
            $accountant->fresh()?->tenants->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_expired_and_unknown_tokens_and_existing_members_are_rejected(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Store']);
        $owner = $this->createMember($tenant, 'owner@example.test');

        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), [
                'email' => 'owner@example.test',
                'role' => 'cashier',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), [
                'email' => 'late@example.test',
                'role' => 'cashier',
            ])
            ->assertCreated();

        $rawToken = $this->extractTokenFromSentMail('late@example.test');
        TenantInvitation::query()->where('email', 'late@example.test')->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->app['auth']->forgetGuards();

        $this->get(route('invitations.show', ['token' => $rawToken]))->assertStatus(410);
        $this->post(route('invitations.accept', ['token' => $rawToken]), [
            'name' => 'Too Late',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertStatus(410);

        $this->get(route('invitations.show', ['token' => 'non-existent-token']))->assertNotFound();
        $this->post(route('invitations.accept', ['token' => 'non-existent-token']))->assertNotFound();
    }

    public function test_tenant_isolation_and_authorization_prevent_cross_tenant_view_or_revocation(): void
    {
        Mail::fake();
        Event::fake([TenantInvitationRevoked::class]);

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $userA = $this->createMember($tenantA, 'usera@example.test');
        $userB = $this->createMember($tenantB, 'userb@example.test');
        $outsider = User::factory()->create();

        $manager = $this->app->make(ManagesTenantContext::class);

        $manager->set($tenantB->id);
        $invitationB = $this->app->make(TenantInvitationService::class)->create($userB, 'secret-b@example.test', 'cashier');

        $manager->set($tenantA->id);

        $this->actingAs($outsider)->getJson(route('core.invitations.index'))->assertForbidden();
        $this->actingAs($outsider)->postJson(route('core.invitations.store'), ['email' => 'x@example.test', 'role' => 'cashier'])->assertForbidden();

        $this->actingAs($userA)
            ->postJson(route('core.invitations.store'), [
                'email' => 'invite-a@example.test',
                'role' => 'manager',
                'tenant_id' => $tenantB->id,
            ])
            ->assertCreated();

        $invitationA = TenantInvitation::query()->where('email', 'invite-a@example.test')->firstOrFail();
        $this->assertSame($tenantA->id, $invitationA->tenant_id);

        $this->actingAs($userA)
            ->getJson(route('core.invitations.index'))
            ->assertOk()
            ->assertJsonCount(1, 'invitations')
            ->assertJsonPath('invitations.0.email', 'invite-a@example.test')
            ->assertDontSee('secret-b@example.test');

        $this->actingAs($userA)
            ->deleteJson(route('core.invitations.destroy', ['invitation' => $invitationB->id]))
            ->assertNotFound();

        $this->assertNotNull(TenantInvitation::withoutTenantScope()->find($invitationB->id));

        $this->actingAs($userA)
            ->deleteJson(route('core.invitations.destroy', ['invitation' => $invitationA->id]))
            ->assertOk()
            ->assertExactJson(['revoked' => true]);

        $this->assertNull(TenantInvitation::withoutTenantScope()->find($invitationA->id));

        Event::assertDispatched(TenantInvitationRevoked::class, static fn (TenantInvitationRevoked $event): bool => $event->invitationId === $invitationA->id
            && $event->tenantId === $tenantA->id
            && $event->revokedBy === $userA->id);
    }

    public function test_guests_cannot_manage_tenant_invitations(): void
    {
        $this->get(route('core.invitations.index'))->assertRedirect(route('login'));
        $this->postJson(route('core.invitations.store'), ['email' => 'x@example.test', 'role' => 'cashier'])->assertUnauthorized();
    }

    public function test_invitation_acceptance_is_rate_limited(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Rate Limited Store']);
        $owner = $this->createMember($tenant);

        $this->app->make(ManagesTenantContext::class)->set($tenant->id);
        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), [
                'email' => 'target@example.test',
                'role' => 'cashier',
            ])
            ->assertCreated();

        $rawToken = $this->extractTokenFromSentMail('target@example.test');
        $this->app->make(ManagesTenantContext::class)->clear();
        $this->app['auth']->forgetGuards();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('invitations.accept', ['token' => $rawToken]), [])
                ->assertUnprocessable();
        }

        $this->postJson(route('invitations.accept', ['token' => $rawToken]), [])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    public function test_an_invitation_is_invalid_once_the_inviter_can_no_longer_grant_its_role(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Demotion Store']);
        $owner = $this->createMember($tenant);
        $manager = $this->createMember($tenant, 'manager@example.test', SystemRole::Manager);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->set($tenant->id);
        $this->actingAs($manager)
            ->postJson(route('core.invitations.store'), ['email' => 'deputy@example.test', 'role' => 'manager'])
            ->assertCreated();
        $rawToken = $this->extractTokenFromSentMail('deputy@example.test');

        $this->app->make(TenantRoleManager::class)->changeRole($owner, $manager, 'cashier');

        $context->clear();
        $this->app['auth']->forgetGuards();

        $this->postJson(route('invitations.accept', ['token' => $rawToken]), [
            'name' => 'Deputy',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertStatus(410)->assertJsonPath('message', __('core::invitations.errors.inviter_no_longer_allowed'));

        $this->assertFalse(User::query()->where('email', 'deputy@example.test')->exists());
        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'deputy@example.test')->value('accepted_at'));
    }

    public function test_an_invitation_is_invalid_once_the_inviter_left_the_tenant(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Leaver Store']);
        $owner = $this->createMember($tenant);
        $manager = $this->createMember($tenant, 'leaver@example.test', SystemRole::Manager);
        $invitee = User::factory()->create(['email' => 'cashier@example.test']);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->set($tenant->id);
        $this->actingAs($manager)
            ->postJson(route('core.invitations.store'), ['email' => 'cashier@example.test', 'role' => 'cashier'])
            ->assertCreated();
        $rawToken = $this->extractTokenFromSentMail('cashier@example.test');

        $this->app->make(TenantRoleManager::class)->removeMember($owner, $manager);
        $context->clear();

        $this->actingAs($invitee)
            ->postJson(route('invitations.accept', ['token' => $rawToken]))
            ->assertStatus(410);

        $this->assertFalse(TenantUser::query()->where('tenant_id', $tenant->id)->where('user_id', $invitee->id)->exists());
    }

    public function test_nobody_can_invite_with_the_owner_role(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Escalation Store']);
        $owner = $this->createMember($tenant);

        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), [
                'email' => 'new-owner@example.test',
                'role' => 'owner',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        try {
            $this->app->make(TenantInvitationService::class)->create($owner, 'new-owner@example.test', 'owner');
            $this->fail('The service must refuse the owner role.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->assertSame(0, TenantInvitation::withoutTenantScope()->count());
        Mail::assertNothingSent();
    }

    public function test_management_routes_are_hidden_while_the_flag_is_off_and_acceptance_stays_live(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Flagged Store']);
        $owner = $this->createMember($tenant);

        $this->app->make(ManagesTenantContext::class)->set($tenant->id);
        $invitation = $this->app->make(TenantInvitationService::class)->create($owner, 'flagged@example.test', 'cashier');
        $rawToken = $this->extractTokenFromSentMail('flagged@example.test');

        $this->disableFeature('core.invitations');

        $this->actingAs($owner)->getJson(route('core.invitations.index'))->assertNotFound();
        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'x@example.test', 'role' => 'cashier'])->assertNotFound();
        $this->actingAs($owner)->deleteJson(route('core.invitations.destroy', ['invitation' => $invitation->id]))->assertNotFound();
        $this->assertNotNull(TenantInvitation::withoutTenantScope()->find($invitation->id));

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->app['auth']->forgetGuards();

        $this->get(route('invitations.show', ['token' => $rawToken]))->assertOk();
    }

    private function createMember(Tenant $tenant, ?string $email = null, SystemRole $role = SystemRole::Owner): User
    {
        return $this->memberWithRole($tenant, $role, $email !== null ? ['email' => $email] : []);
    }

    private function extractTokenFromSentMail(string $email): string
    {
        $capturedUrl = null;

        Mail::assertSent(TenantInvitationMail::class, static function (TenantInvitationMail $mail) use ($email, &$capturedUrl): bool {
            if (! $mail->hasTo($email)) {
                return false;
            }

            $capturedUrl = $mail->acceptUrl;

            return true;
        });

        $this->assertIsString($capturedUrl);
        $path = (string) parse_url($capturedUrl, PHP_URL_PATH);

        return basename($path);
    }
}
