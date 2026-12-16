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

        $this->grantPlan($tenant);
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

        $this->grantPlan($tenant);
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
            'terms_accepted' => true,
            'privacy_accepted' => true,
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

        $this->grantPlan($tenantA);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $this->grantPlan($tenantB);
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
            ->post(route('invitations.accept', ['token' => $rawToken]), ['terms_accepted' => true, 'privacy_accepted' => true])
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

        $this->grantPlan($tenant);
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

        $this->grantPlan($tenantA);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $this->grantPlan($tenantB);
        $userA = $this->createMember($tenantA, 'usera@example.test');
        $userB = $this->createMember($tenantB, 'userb@example.test');
        $outsider = User::factory()->create();

        $manager = $this->app->make(ManagesTenantContext::class);

        $manager->set($tenantB->id);
        $invitationB = $this->app->make(TenantInvitationService::class)->create($userB, 'secret-b@example.test', 'cashier');

        $manager->set($tenantA->id);

        $this->actingAs($outsider)->getJson(route('core.invitations.index'))->assertConflict();
        $this->actingAs($outsider)->postJson(route('core.invitations.store'), ['email' => 'x@example.test', 'role' => 'cashier'])->assertConflict();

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

        $this->grantPlan($tenant);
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

        $this->grantPlan($tenant);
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
            'terms_accepted' => true,
            'privacy_accepted' => true,
        ])->assertStatus(410)->assertJsonPath('message', __('core::invitations.errors.inviter_no_longer_allowed'));

        $this->assertFalse(User::query()->where('email', 'deputy@example.test')->exists());
        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'deputy@example.test')->value('accepted_at'));
    }

    public function test_an_invitation_is_invalid_once_the_inviter_left_the_tenant(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Leaver Store']);

        $this->grantPlan($tenant);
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
            ->postJson(route('invitations.accept', ['token' => $rawToken]), ['terms_accepted' => true, 'privacy_accepted' => true])
            ->assertStatus(410);

        $this->assertFalse(TenantUser::query()->where('tenant_id', $tenant->id)->where('user_id', $invitee->id)->exists());
    }

    public function test_nobody_can_invite_with_the_owner_role(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Escalation Store']);

        $this->grantPlan($tenant);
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

        $this->grantPlan($tenant);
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

    public function test_the_invitation_list_reports_pending_expired_and_accepted_status(): void
    {
        $tenant = Tenant::create(['name' => 'Status Store']);
        $this->grantPlan($tenant);
        $owner = $this->createMember($tenant);
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        foreach ([
            'pending@example.test' => [now()->addDay(), null],
            'expired@example.test' => [now()->subDay(), null],
            'accepted@example.test' => [now()->addDay(), now()->subHour()],
            'accepted-and-old@example.test' => [now()->subDay(), now()->subDays(2)],
        ] as $email => [$expiresAt, $acceptedAt]) {
            TenantInvitation::query()->create([
                'email' => $email,
                'role' => 'cashier',
                'token_hash' => hash('sha256', $email),
                'invited_by' => $owner->id,
                'expires_at' => $expiresAt,
                'accepted_at' => $acceptedAt,
            ]);
        }

        $statuses = [];

        foreach ($this->actingAs($owner)->getJson(route('core.invitations.index'))->assertOk()->json('invitations') as $invitation) {
            $statuses[(string) $invitation['email']] = (string) $invitation['status'];
        }

        ksort($statuses);

        $this->assertSame([
            'accepted-and-old@example.test' => 'accepted',
            'accepted@example.test' => 'accepted',
            'expired@example.test' => 'expired',
            'pending@example.test' => 'pending',
        ], $statuses);

        $this->actingAs($owner)
            ->get(route('core.invitations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/Invitations')
                ->has('invitations', 4)
                ->where('invitations.0.status', fn (string $status): bool => in_array($status, ['pending', 'expired', 'accepted'], true)));
    }

    public function test_the_invitation_list_is_empty_for_a_workspace_without_invitations(): void
    {
        $tenant = Tenant::create(['name' => 'Empty Store']);
        $this->grantPlan($tenant);
        $owner = $this->createMember($tenant);
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($owner)
            ->get(route('core.invitations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('core/Invitations')->has('invitations', 0));
    }

    public function test_invitation_status_and_empty_state_texts_exist_in_both_languages(): void
    {
        foreach (['en', 'hu'] as $locale) {
            foreach (['status.pending', 'status.expired', 'status.accepted', 'dates.pending', 'dates.expired', 'dates.accepted', 'empty.title', 'empty.description'] as $key) {
                $this->assertNotSame("core::invitations.{$key}", __("core::invitations.{$key}", [], $locale), "{$locale} {$key}");
            }
        }

        $this->assertSame('Lejárt', __('core::invitations.status.expired', [], 'hu'));
    }

    public function test_an_expired_or_used_invitation_link_shows_the_translated_branded_page_even_in_debug_mode(): void
    {
        Mail::fake();
        config(['app.debug' => true]);

        $tenant = Tenant::create(['name' => 'Gone Store']);

        $this->grantPlan($tenant);
        $owner = $this->createMember($tenant);
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        foreach (['expired@example.test', 'used@example.test'] as $email) {
            $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => $email, 'role' => 'cashier'])->assertCreated();
        }

        $expiredToken = $this->extractTokenFromSentMail('expired@example.test');
        $usedToken = $this->extractTokenFromSentMail('used@example.test');
        TenantInvitation::query()->where('email', 'expired@example.test')->update(['expires_at' => now()->subMinute()]);
        TenantInvitation::query()->where('email', 'used@example.test')->update(['accepted_at' => now()]);

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->app['auth']->forgetGuards();

        foreach ([[$expiredToken, 'hu', 'Ez a meghívó lejárt.'], [$usedToken, 'en', 'This invitation has already been used.']] as [$token, $locale, $message]) {
            $response = $this->withSession(['locale' => $locale])->get(route('invitations.show', ['token' => $token]));

            $response->assertStatus(410)->assertSee($message, false)->assertSee('<html lang="'.$locale.'">', false);
            $content = (string) $response->getContent();
            $this->assertLessThan(20000, strlen($content));
            $this->assertStringNotContainsString('Something is broken', $content);
            $this->assertStringNotContainsString('Symfony', $content);
            $this->assertStringNotContainsString($token, $content);
        }
    }

    public function test_accepting_with_a_different_account_shows_the_translated_forbidden_page(): void
    {
        Mail::fake();

        $tenant = Tenant::create(['name' => 'Mismatch Store']);

        $this->grantPlan($tenant);
        $owner = $this->createMember($tenant);
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'invited@example.test', 'role' => 'cashier'])->assertCreated();
        $token = $this->extractTokenFromSentMail('invited@example.test');
        $this->app->make(ManagesTenantContext::class)->clear();
        $this->app['auth']->forgetGuards();

        $this->actingAs(User::factory()->create(['email' => 'someone-else@example.test']))
            ->withSession(['locale' => 'hu'])
            ->get(route('invitations.show', ['token' => $token]))
            ->assertForbidden()
            ->assertSee('Ez a meghívó egy másik e-mail-címre szól.', false)
            ->assertSee('Nincs hozzáférésed', false)
            ->assertSee('<html lang="hu">', false);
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
