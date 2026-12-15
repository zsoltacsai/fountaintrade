<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Models\User;
use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Role;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class MembersAndRolesPagesTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $selectionKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->tenant = Tenant::create(['name' => 'Page Store']);
        $this->selectionKey = $this->actAsTenant($this->tenant);
    }

    public function test_the_members_page_lists_only_the_current_tenant_with_the_actions_the_actor_may_take(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->memberWithRole($foreign, SystemRole::Owner);

        $this->actingAs($manager)
            ->get(route('core.members.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/Members')
                ->has('members', 3)
                ->where('canManage', true)
                ->where('isOwner', false)
                ->where('members.0.id', $owner->id)
                ->where('members.0.is_owner', true)
                ->where('members.0.can_change_role', false)
                ->where('members.0.can_remove', false)
                ->where('members.1.id', $manager->id)
                ->where('members.1.is_self', true)
                ->where('members.1.can_change_role', false)
                ->where('members.2.id', $cashier->id)
                ->where('members.2.role_labels', ['Cashier'])
                ->where('members.2.can_change_role', true)
                ->where('members.2.can_remove', true)
                ->where('members.2.can_transfer_ownership', false)
                ->where('roles', fn (mixed $roles): bool => $roles instanceof Collection && $roles->pluck('name')->all() === ['manager', 'cashier', 'accountant']));
    }

    public function test_the_members_page_exposes_the_invitation_link_only_while_the_invitations_flag_is_active(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.members.index'))
            ->assertInertia(fn (Assert $page) => $page->where('invitationsEnabled', false));

        $this->enableFeature('core.invitations');

        $this->actingAs($owner)
            ->get(route('core.members.index'))
            ->assertInertia(fn (Assert $page) => $page->where('invitationsEnabled', true));
    }

    public function test_the_owner_sees_the_ownership_transfer_on_non_owners_only(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($owner)
            ->get(route('core.members.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('isOwner', true)
                ->where('members.0.can_transfer_ownership', false)
                ->where('members.1.can_transfer_ownership', true)
                ->where('members.1.can_change_role', true));
    }

    public function test_a_viewer_gets_the_member_list_without_any_action(): void
    {
        $this->grantCustomRoles($this->tenant);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->createCustomRole($this->tenant, $owner, 'Viewer', ['core.members.view']);
        $viewer = $this->memberWithRole($this->tenant, 'Viewer');

        $this->actingAs($viewer)
            ->get(route('core.members.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->where('roles', [])
                ->where('members.0.can_change_role', false)
                ->where('members.0.can_remove', false));
    }

    public function test_the_members_and_roles_pages_are_forbidden_without_the_view_permission(): void
    {
        $this->memberWithRole($this->tenant, SystemRole::Owner);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($cashier)->get(route('core.members.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('core.roles.index'))->assertForbidden();
    }

    public function test_changing_a_role_from_the_page_redirects_back_and_audits_it(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $target = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->put(route('core.members.role.update', ['member' => $target->id]), ['role' => 'manager'])
            ->assertRedirect();

        $this->assertSame(['manager'], $this->rolesOf($target));
        $this->assertSame($target->id, (int) $this->auditRow('role.assigned')['subject_id']);
    }

    public function test_a_business_rule_failure_from_the_page_redirects_back_without_changing_anything(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->delete(route('core.members.destroy', ['member' => $owner->id]))
            ->assertRedirect();

        $this->assertSame(['owner'], $this->rolesOf($owner));
        $this->assertSame(1, DB::table('core_tenant_user')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_removing_a_member_from_the_page_redirects_back(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $target = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->delete(route('core.members.destroy', ['member' => $target->id]))
            ->assertRedirect();

        $this->assertSame(0, DB::table('core_tenant_user')->where('tenant_id', $this->tenant->id)->where('user_id', $target->id)->count());
        $this->auditRow('role.revoked');
    }

    public function test_a_member_of_another_tenant_cannot_be_changed_from_the_page(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $outsider = $this->memberWithRole($foreign, SystemRole::Cashier);

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->put(route('core.members.role.update', ['member' => $outsider->id]), ['role' => 'manager'])
            ->assertRedirect();

        $this->assertSame(['cashier'], $this->app->make(ManagesTenantContext::class)->runAs($foreign->id, fn (): array => $this->rolesOf($outsider)));
    }

    public function test_the_ownership_transfer_needs_a_recent_password_confirmation(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $target = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->post(route('core.members.ownership.store', ['member' => $target->id]), ['actor_role' => 'manager'])
            ->assertRedirectToRoute('password.confirm');

        $this->assertSame(['manager'], $this->rolesOf($target));

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->withHeaders($this->inertiaHeaders())
            ->post(route('core.members.ownership.store', ['member' => $target->id]), ['actor_role' => 'manager'])
            ->assertRedirect();

        $this->assertSame(['owner'], $this->rolesOf($target));
        $this->assertSame(['manager'], $this->rolesOf($owner));
    }

    public function test_the_roles_page_shows_system_and_custom_roles_with_the_permission_catalog(): void
    {
        $this->grantCustomRoles($this->tenant);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $custom = $this->createCustomRole($this->tenant, $owner, 'Stock keeper', ['core.members.view']);
        $this->memberWithRole($this->tenant, 'Stock keeper');

        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->grantCustomRoles($foreign);
        $foreignOwner = $this->memberWithRole($foreign, SystemRole::Owner);
        $this->createCustomRole($foreign, $foreignOwner, 'Foreign only', []);

        $this->actingAs($owner)
            ->get(route('core.roles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/Roles')
                ->where('canManage', true)
                ->where('customRolesEnabled', true)
                ->where('roles', fn (mixed $roles): bool => $roles instanceof Collection && $roles->pluck('name')->all() === ['owner', 'manager', 'cashier', 'accountant', 'Stock keeper'])
                ->where('roles.4.id', $custom->id)
                ->where('roles.4.members_count', 1)
                ->where('roles.4.system', false)
                ->where('roles.0.label', 'Owner')
                ->where('permissionGroups', fn (mixed $groups): bool => $groups instanceof Collection
                    && $groups->flatMap(fn (array $group): array => $group['permissions'])
                        ->contains(fn (array $permission): bool => $permission['name'] === 'core.members.view'
                            && $permission['description'] !== ''
                            && $permission['held'] === true)));
    }

    public function test_every_declared_permission_has_an_english_and_a_hungarian_label(): void
    {
        foreach ($this->app->make(PermissionCatalog::class)->active() as $permission) {
            foreach (['en', 'hu'] as $locale) {
                $this->assertTrue(
                    Lang::has('core::permissions.labels.'.$permission->name, $locale, false),
                    "Missing [{$locale}] label for permission [{$permission->name}] in core::permissions.labels.",
                );
            }

            $this->assertTrue(
                Lang::has('core::permissions.groups.'.$permission->module, 'en', false),
                "Missing group label for module [{$permission->module}].",
            );
        }
    }

    public function test_custom_roles_need_the_entitlement_for_every_change_but_listing_does_not(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.roles.index'))
            ->assertInertia(fn (Assert $page) => $page->where('customRolesEnabled', false)->where('canManage', true));

        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Stock keeper', 'permissions' => []])
            ->assertForbidden()
            ->assertJsonPath('message', __('core::roles.errors.custom_roles_not_entitled'));

        $this->grantCustomRoles($this->tenant, 'business');
        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Stock keeper', 'permissions' => []])
            ->assertForbidden();

        $this->grantCustomRoles($this->tenant, 'premium');
        $roleId = $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Stock keeper', 'permissions' => []])
            ->assertCreated()
            ->json('role.id');

        $this->grantCustomRoles($this->tenant, 'start');
        $this->actingAs($owner)
            ->putJson(route('core.roles.update', ['role' => $roleId]), ['name' => 'Stock manager', 'permissions' => []])
            ->assertForbidden();

        $this->actingAs($owner)
            ->deleteJson(route('core.roles.destroy', ['role' => $roleId]))
            ->assertForbidden()
            ->assertJsonPath('message', __('core::roles.errors.custom_roles_not_entitled'));

        $this->grantCustomRoles($this->tenant, 'premium');
        $this->actingAs($owner)
            ->deleteJson(route('core.roles.destroy', ['role' => $roleId]))
            ->assertOk();
    }

    public function test_the_entitlement_of_one_tenant_does_not_enable_custom_roles_in_another(): void
    {
        $this->grantCustomRoles($this->tenant);
        $other = Tenant::create(['name' => 'Other Store']);
        $otherOwner = $this->memberWithRole($other, SystemRole::Owner);
        $this->actAsTenant($other);

        $this->actingAs($otherOwner)
            ->postJson(route('core.roles.store'), ['name' => 'Stock keeper', 'permissions' => []])
            ->assertForbidden();
    }

    public function test_creating_a_custom_role_from_the_page_redirects_back(): void
    {
        $this->grantCustomRoles($this->tenant);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->post(route('core.roles.store'), ['name' => 'Stock keeper', 'permissions' => ['core.members.view']])
            ->assertRedirect();

        $this->assertTrue(Role::query()->where('tenant_id', $this->tenant->id)->where('name', 'Stock keeper')->exists());
        $this->auditRow('role.created');
    }

    public function test_the_matrix_data_shows_each_system_role_read_only_and_the_audit_permission_for_the_owner_only(): void
    {
        $this->grantCustomRoles($this->tenant);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $system = Role::query()->system()->where('name', 'manager')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('core.roles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('roles.0.permissions', fn (mixed $permissions): bool => $permissions instanceof Collection && $permissions->contains('core.audit.view'))
                ->where('roles.1.permissions', fn (mixed $permissions): bool => $permissions instanceof Collection && ! $permissions->contains('core.audit.view'))
                ->where('permissionGroups', fn (mixed $groups): bool => $groups instanceof Collection
                    && $groups->flatMap(fn (array $group): array => $group['permissions'])->pluck('name')->contains('core.audit.view')));

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->put(route('core.roles.update', ['role' => $system->id]), ['name' => 'Manager', 'permissions' => ['core.audit.view']])
            ->assertRedirect();
        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->delete(route('core.roles.destroy', ['role' => $system->id]))
            ->assertRedirect();

        $this->assertNotContains('core.audit.view', Role::query()->system()->where('name', 'manager')->firstOrFail()->permissionNames());
        $this->assertNotNull(Role::query()->find($system->id));
    }

    public function test_deleting_a_role_that_is_still_in_use_reports_a_validation_error_on_the_page(): void
    {
        $this->grantCustomRoles($this->tenant);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $role = $this->createCustomRole($this->tenant, $owner, 'Stock keeper', []);
        $this->memberWithRole($this->tenant, 'Stock keeper');

        $this->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->delete(route('core.roles.destroy', ['role' => $role->id]))
            ->assertRedirect()
            ->assertSessionHasErrors('role');

        $this->assertNotNull(Role::query()->find($role->id));
    }

    /**
     * @return array<string, string>
     */
    private function inertiaHeaders(): array
    {
        return ['X-Inertia' => 'true', 'X-Tenant-Selection' => $this->selectionKey];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function createCustomRole(Tenant $tenant, User $owner, string $name, array $permissions): Role
    {
        return $this->app->make(ManagesTenantContext::class)->runAs(
            $tenant->id,
            fn (): Role => $this->app->make(CustomRoleService::class)->create($owner, $name, $permissions),
        );
    }

    /**
     * @return list<string>
     */
    private function rolesOf(User $user): array
    {
        return $this->app->make(TenantPermissions::class)->rolesFor($user);
    }
}
