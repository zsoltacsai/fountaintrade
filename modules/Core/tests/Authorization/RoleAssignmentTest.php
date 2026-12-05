<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Events\RoleAssigned;
use FountainTrade\Core\Events\RoleRevoked;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Models\TenantUser;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RoleAssignmentTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.invitations');
        $this->enableFeature('core.members');
        $this->tenant = Tenant::create(['name' => 'Role Store']);
        $this->grantCustomRoles($this->tenant);
        $this->actAsTenant($this->tenant);
        Mail::fake();
    }

    /**
     * @return iterable<string, array{SystemRole, string, int}>
     */
    public static function invitationLevels(): iterable
    {
        yield 'owner invites manager' => [SystemRole::Owner, 'manager', 201];
        yield 'owner invites accountant' => [SystemRole::Owner, 'accountant', 201];
        yield 'owner cannot invite owner' => [SystemRole::Owner, 'owner', 422];
        yield 'manager invites manager' => [SystemRole::Manager, 'manager', 201];
        yield 'manager invites cashier' => [SystemRole::Manager, 'cashier', 201];
        yield 'manager invites accountant' => [SystemRole::Manager, 'accountant', 201];
        yield 'manager cannot invite owner' => [SystemRole::Manager, 'owner', 422];
        yield 'cashier cannot invite' => [SystemRole::Cashier, 'cashier', 403];
        yield 'accountant cannot invite' => [SystemRole::Accountant, 'accountant', 403];
    }

    #[DataProvider('invitationLevels')]
    public function test_an_invitation_grants_at_most_the_inviters_own_level(SystemRole $inviterRole, string $role, int $status): void
    {
        $inviter = $this->memberWithRole($this->tenant, $inviterRole);

        $this->actingAs($inviter)
            ->postJson(route('core.invitations.store'), ['email' => 'new@example.test', 'role' => $role])
            ->assertStatus($status);

        $this->assertSame($status === 201 ? 1 : 0, TenantInvitation::query()->count());
    }

    public function test_a_custom_role_above_the_inviters_permissions_cannot_be_invited(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $this->app->make(CustomRoleService::class)->create($owner, 'Settings admin', ['core.settings.manage']);
        $this->app->make(CustomRoleService::class)->create($owner, 'Viewer', ['core.settings.view']);

        $this->actingAs($manager)
            ->postJson(route('core.invitations.store'), ['email' => 'admin@example.test', 'role' => 'Settings admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->actingAs($manager)
            ->postJson(route('core.invitations.store'), ['email' => 'viewer@example.test', 'role' => 'Viewer'])
            ->assertCreated();

        $this->actingAs($manager)
            ->get(route('core.invitations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/Invitations')
                ->where('roles', [
                    ['name' => 'manager', 'label' => 'Manager'],
                    ['name' => 'cashier', 'label' => 'Cashier'],
                    ['name' => 'accountant', 'label' => 'Accountant'],
                    ['name' => 'Viewer', 'label' => 'Viewer'],
                ]));
    }

    public function test_the_last_owner_can_neither_leave_nor_demote_itself(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->putJson(route('core.members.role.update', ['member' => $owner->id]), ['role' => 'manager'])
            ->assertUnprocessable()
            ->assertJsonPath('message', __('core::roles.errors.last_owner'));
        $this->actingAs($owner)
            ->deleteJson(route('core.members.destroy', ['member' => $owner->id]))
            ->assertUnprocessable()
            ->assertJsonPath('message', __('core::roles.errors.last_owner'));

        $this->assertSame(1, $this->ownerCount());
        $this->assertTrue($this->app->make(TenantPermissions::class)->hasRole($owner, SystemRole::Owner));
    }

    public function test_an_actor_cannot_change_its_own_role_or_remove_itself_even_while_another_owner_remains(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        foreach ([[$owner, 'manager'], [$manager, 'cashier']] as [$actor, $role]) {
            $this->actingAs($actor)
                ->putJson(route('core.members.role.update', ['member' => $actor->id]), ['role' => $role])
                ->assertUnprocessable()
                ->assertJsonPath('message', __('core::roles.errors.self_management'));
            $this->actingAs($actor)
                ->deleteJson(route('core.members.destroy', ['member' => $actor->id]))
                ->assertUnprocessable()
                ->assertJsonPath('message', __('core::roles.errors.self_management'));
        }

        $permissions = $this->app->make(TenantPermissions::class);
        $this->assertSame(2, $this->ownerCount());
        $this->assertSame(['manager'], $permissions->rolesFor($manager));
        $this->assertTrue($this->app->make(TenantRoleManager::class)->isActiveMember($this->tenant->id, $manager));
    }

    public function test_another_owner_can_still_demote_an_owner_and_the_last_owner_stays_protected(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $secondOwner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($secondOwner)
            ->putJson(route('core.members.role.update', ['member' => $owner->id]), ['role' => 'manager'])
            ->assertOk()
            ->assertJsonPath('member.roles', ['manager']);

        $this->assertSame(1, $this->ownerCount());

        $this->actingAs($secondOwner)
            ->deleteJson(route('core.members.destroy', ['member' => $secondOwner->id]))
            ->assertUnprocessable();
        $this->actingAs($secondOwner)
            ->putJson(route('core.members.role.update', ['member' => $secondOwner->id]), ['role' => 'cashier'])
            ->assertUnprocessable();

        $this->assertSame(1, $this->ownerCount());
    }

    public function test_only_an_owner_can_demote_or_remove_an_owner(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $secondOwner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)
            ->putJson(route('core.members.role.update', ['member' => $owner->id]), ['role' => 'cashier'])
            ->assertForbidden();
        $this->actingAs($manager)
            ->deleteJson(route('core.members.destroy', ['member' => $owner->id]))
            ->assertForbidden();

        $this->assertSame(2, $this->ownerCount());

        $this->actingAs($secondOwner)
            ->deleteJson(route('core.members.destroy', ['member' => $owner->id]))
            ->assertOk();

        $this->assertSame(1, $this->ownerCount());
    }

    public function test_a_member_cannot_promote_itself(): void
    {
        $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)
            ->putJson(route('core.members.role.update', ['member' => $manager->id]), ['role' => 'owner'])
            ->assertUnprocessable();

        $this->assertSame(['manager'], $this->app->make(TenantPermissions::class)->rolesFor($manager));
    }

    public function test_the_owner_role_is_only_given_by_an_ownership_transfer(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($owner)
            ->putJson(route('core.members.role.update', ['member' => $manager->id]), ['role' => 'owner'])
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->postJson(route('core.members.ownership.store', ['member' => $manager->id]))
            ->assertStatus(423);

        $this->assertFalse($this->app->make(TenantPermissions::class)->hasRole($manager, SystemRole::Owner));

        $this->actingAs($manager)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.ownership.store', ['member' => $cashier->id]))
            ->assertForbidden();

        Event::fake([RoleAssigned::class, RoleRevoked::class]);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('core.members.ownership.store', ['member' => $manager->id]), ['actor_role' => 'manager'])
            ->assertOk()
            ->assertJsonPath('member.roles', ['owner']);

        $permissions = $this->app->make(TenantPermissions::class);
        $this->assertTrue($permissions->hasRole($manager, SystemRole::Owner));
        $this->assertFalse($permissions->hasRole($owner, SystemRole::Owner));
        $this->assertSame(['manager'], $permissions->rolesFor($owner));

        Event::assertDispatched(RoleAssigned::class, fn (RoleAssigned $event): bool => $event->userId === $manager->id
            && $event->role === 'owner' && $event->tenantId === $this->tenant->id && $event->actorId === $owner->id && $event->systemRole);
        Event::assertDispatched(RoleRevoked::class, fn (RoleRevoked $event): bool => $event->userId === $manager->id && $event->role === 'manager');
        Event::assertDispatched(RoleRevoked::class, fn (RoleRevoked $event): bool => $event->userId === $owner->id && $event->role === 'owner');
        Event::assertDispatched(RoleAssigned::class, fn (RoleAssigned $event): bool => $event->userId === $owner->id && $event->role === 'manager');
    }

    public function test_a_manager_cannot_manage_a_member_with_more_permissions_and_cannot_promote_beyond_itself(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $settingsAdmin = $this->app->make(CustomRoleService::class)->create($owner, 'Settings admin', ['core.settings.manage', 'core.settings.view']);
        $admin = $this->memberWithRole($this->tenant, $settingsAdmin->name);

        $this->actingAs($manager)
            ->putJson(route('core.members.role.update', ['member' => $cashier->id]), ['role' => 'Settings admin'])
            ->assertForbidden();
        $this->actingAs($manager)
            ->putJson(route('core.members.role.update', ['member' => $admin->id]), ['role' => 'cashier'])
            ->assertForbidden();
        $this->actingAs($manager)
            ->deleteJson(route('core.members.destroy', ['member' => $admin->id]))
            ->assertForbidden();
        $this->actingAs($manager)
            ->putJson(route('core.members.role.update', ['member' => $cashier->id]), ['role' => 'accountant'])
            ->assertOk()
            ->assertJsonPath('member.roles', ['accountant']);
        $this->actingAs($manager)
            ->putJson(route('core.members.role.update', ['member' => $cashier->id]), ['role' => 'missing'])
            ->assertUnprocessable();
    }

    public function test_removing_a_member_ends_the_membership_and_the_permissions(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        Event::fake([RoleRevoked::class]);

        $this->actingAs($owner)
            ->deleteJson(route('core.members.destroy', ['member' => $manager->id]))
            ->assertOk();

        $this->assertFalse(TenantUser::query()->where('tenant_id', $this->tenant->id)->where('user_id', $manager->id)->exists());
        $this->assertSame([], $this->app->make(TenantPermissions::class)->permissionsFor($manager));
        Event::assertDispatched(RoleRevoked::class, fn (RoleRevoked $event): bool => $event->userId === $manager->id
            && $event->role === 'manager' && $event->actorId === $owner->id);

        $this->actingAs($manager)->getJson(route('core.members.index'))->assertConflict();
        $this->actingAs($owner)
            ->deleteJson(route('core.members.destroy', ['member' => $manager->id]))
            ->assertNotFound();
    }

    public function test_a_revoked_role_loses_its_permissions_immediately(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $permissions = $this->app->make(TenantPermissions::class);

        $this->assertTrue($permissions->allows($manager, 'core.members.view'));
        $this->actingAs($manager)->getJson(route('core.members.index'))->assertOk();

        $this->app->make(TenantRoleManager::class)->changeRole($owner, $manager, 'cashier');

        $this->assertFalse($permissions->allows($manager, 'core.members.view'));
        $this->actingAs($manager)->getJson(route('core.members.index'))->assertForbidden();
        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where(
                'auth.permissions',
                $this->app->make(PermissionCatalog::class)->grantsFor(SystemRole::Cashier),
            ));
    }

    public function test_a_permission_removed_from_a_custom_role_is_gone_on_the_next_check(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customRoles = $this->app->make(CustomRoleService::class);
        $viewer = $customRoles->create($owner, 'Viewer', ['core.members.view']);
        $member = $this->memberWithRole($this->tenant, 'Viewer');

        $this->actingAs($member)->getJson(route('core.members.index'))->assertOk();

        $customRoles->update($owner, $viewer, 'Viewer', []);

        $this->assertFalse($this->app->make(TenantPermissions::class)->allows($member, 'core.members.view'));
        $this->actingAs($member)->getJson(route('core.members.index'))->assertForbidden();
    }

    private function ownerCount(): int
    {
        return count(array_filter(
            $this->app->make(TenantRoleManager::class)->members(),
            static fn (array $member): bool => in_array('owner', $member['roles'], true),
        ));
    }
}
