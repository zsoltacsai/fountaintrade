<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Authorization\RoleAssignmentException;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Models\Role;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CustomRoleTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->tenant = Tenant::create(['name' => 'Custom Store']);
        $this->grantCustomRoles($this->tenant);
        $this->actAsTenant($this->tenant);
    }

    public function test_an_owner_creates_updates_and_deletes_a_custom_role(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $created = $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => '  Stock keeper ', 'permissions' => ['core.settings.view', 'core.members.view']])
            ->assertCreated()
            ->assertJsonPath('role.name', 'Stock keeper')
            ->assertJsonPath('role.system', false)
            ->assertJsonPath('role.permissions', ['core.members.view', 'core.settings.view'])
            ->assertJsonMissingPath('role.tenant_id')
            ->json('role.id');

        $this->assertIsInt($created);
        $role = Role::query()->whereKey($created)->firstOrFail();
        $this->assertSame($this->tenant->id, $role->tenant_id);

        $this->actingAs($owner)
            ->putJson(route('core.roles.update', ['role' => $role->id]), ['name' => 'Warehouse', 'permissions' => ['core.members.view']])
            ->assertOk()
            ->assertJsonPath('role.name', 'Warehouse')
            ->assertJsonPath('role.permissions', ['core.members.view']);

        $member = $this->memberWithRole($this->tenant, 'Warehouse');
        $this->assertSame(['core.members.view'], $this->app->make(TenantPermissions::class)->permissionsFor($member));

        $this->actingAs($owner)
            ->deleteJson(route('core.roles.destroy', ['role' => $role->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->actingAs($owner)
            ->putJson(route('core.members.role.update', ['member' => $member->id]), ['role' => 'cashier'])
            ->assertOk();

        $this->actingAs($owner)
            ->deleteJson(route('core.roles.destroy', ['role' => $role->id]))
            ->assertOk();

        $this->assertNull(Role::query()->find($role->id));
    }

    public function test_reserved_duplicate_and_unknown_inputs_are_rejected(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Manager', 'permissions' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Viewer', 'permissions' => ['core.nope.view']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permissions.0');
        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => str_repeat('x', 65), 'permissions' => []])
            ->assertUnprocessable();
        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Viewer', 'permissions' => []])
            ->assertCreated();
        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Viewer', 'permissions' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_system_roles_cannot_be_edited_or_deleted(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = Role::query()->system()->where('name', 'manager')->firstOrFail();

        $this->actingAs($owner)
            ->putJson(route('core.roles.update', ['role' => $manager->id]), ['name' => 'Boss', 'permissions' => []])
            ->assertUnprocessable();
        $this->actingAs($owner)
            ->deleteJson(route('core.roles.destroy', ['role' => $manager->id]))
            ->assertUnprocessable();

        $this->assertSame('manager', $manager->fresh()?->name);
    }

    public function test_the_role_list_shows_permissions_and_assignability(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        /** @var list<array{name: string, system: bool, permissions: list<string>, assignable: bool}> $list */
        $list = $this->actingAs($manager)->getJson(route('core.roles.index'))->assertOk()->json('roles');
        $roles = array_column($list, null, 'name');

        $this->assertFalse($roles['owner']['assignable']);
        $this->assertTrue($roles['manager']['assignable']);
        $this->assertTrue($roles['cashier']['assignable']);
        $this->assertSame(
            $this->app->make(PermissionCatalog::class)->grantsFor(SystemRole::Accountant),
            $roles['accountant']['permissions'],
        );
        $this->assertTrue($roles['accountant']['system']);
    }

    public function test_a_role_manager_cannot_edit_a_role_that_holds_more_than_they_do(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $senior = $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Senior', 'permissions' => ['core.members.view', 'core.settings.view', 'core.roles.view']])
            ->assertCreated()
            ->json('role.id');
        $this->actingAs($owner)
            ->postJson(route('core.roles.store'), ['name' => 'Role admin', 'permissions' => ['core.roles.view', 'core.roles.manage']])
            ->assertCreated();
        $roleAdmin = $this->memberWithRole($this->tenant, 'Role admin');

        $this->actingAs($roleAdmin)
            ->putJson(route('core.roles.update', ['role' => $senior]), ['name' => 'Senior', 'permissions' => []])
            ->assertForbidden();
        $this->actingAs($roleAdmin)
            ->putJson(route('core.roles.update', ['role' => $senior]), ['name' => 'Renamed', 'permissions' => ['core.roles.view']])
            ->assertForbidden();

        $role = Role::query()->whereKey($senior)->firstOrFail();
        $this->assertSame('Senior', $role->name);
        $this->assertEqualsCanonicalizing(['core.members.view', 'core.settings.view', 'core.roles.view'], $role->permissions()->pluck('name')->all());

        $this->actingAs($owner)
            ->putJson(route('core.roles.update', ['role' => $senior]), ['name' => 'Senior', 'permissions' => ['core.members.view']])
            ->assertOk();
    }

    public function test_the_service_refuses_an_actor_without_the_roles_manage_permission(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $service = $this->app->make(CustomRoleService::class);
        $role = $service->create($owner, 'Viewer', ['core.members.view']);

        foreach ([
            'create' => static fn () => $service->create($manager, 'Other', ['core.members.view']),
            'update' => static fn () => $service->update($manager, $role, 'Viewer', ['core.members.view']),
            'delete' => static fn () => $service->delete($manager, $role),
        ] as $name => $call) {
            try {
                $call();
                $this->fail("The service {$name} accepted an actor without core.roles.manage.");
            } catch (RoleAssignmentException $exception) {
                $this->assertSame('core::roles.errors.roles_manage_required', $exception->translationKey(), $name);
                $this->assertSame(403, $exception->statusCode(), $name);
            }
        }

        $this->assertNotNull(Role::query()->find($role->id));
        $this->assertSame(['core.members.view'], $role->fresh()?->permissions()->pluck('name')->all());
        $this->assertSame(1, Role::query()->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_the_service_refuses_create_and_update_without_the_custom_roles_entitlement_but_still_deletes(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $service = $this->app->make(CustomRoleService::class);
        $role = $service->create($owner, 'Viewer', ['core.members.view']);

        $this->grantCustomRoles($this->tenant, 'start');

        foreach ([
            'create' => static fn () => $service->create($owner, 'Other', []),
            'update' => static fn () => $service->update($owner, $role, 'Renamed', []),
        ] as $name => $call) {
            try {
                $call();
                $this->fail("The service {$name} ran without the custom roles entitlement.");
            } catch (RoleAssignmentException $exception) {
                $this->assertSame('core::roles.errors.custom_roles_not_entitled', $exception->translationKey(), $name);
            }
        }

        $this->assertSame('Viewer', $role->fresh()?->name);

        $service->delete($owner, $role);

        $this->assertNull(Role::query()->find($role->id));
    }

    public function test_the_service_does_not_let_an_actor_raise_a_role_above_their_own_permissions(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $service = $this->app->make(CustomRoleService::class);
        $service->create($owner, 'Role admin', ['core.roles.view', 'core.roles.manage']);
        $plain = $service->create($owner, 'Plain', ['core.roles.view']);
        $roleAdmin = $this->memberWithRole($this->tenant, 'Role admin');

        try {
            $service->update($roleAdmin, $plain, 'Plain', ['core.roles.view', 'core.settings.manage']);
            $this->fail('The service let the actor grant a permission they do not hold.');
        } catch (RoleAssignmentException $exception) {
            $this->assertSame('core::roles.errors.role_not_assignable', $exception->translationKey());
        }

        $this->assertSame(['core.roles.view'], $plain->fresh()?->permissions()->pluck('name')->all());
    }

    public function test_the_service_does_not_let_a_role_manager_delete_a_role_that_holds_more_than_they_do(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $service = $this->app->make(CustomRoleService::class);
        $service->create($owner, 'Role admin', ['core.roles.view', 'core.roles.manage']);
        $senior = $service->create($owner, 'Senior', ['core.roles.view', 'core.settings.manage']);
        $roleAdmin = $this->memberWithRole($this->tenant, 'Role admin');

        try {
            $service->delete($roleAdmin, $senior);
            $this->fail('The service let the actor delete a role that holds more than they do.');
        } catch (RoleAssignmentException $exception) {
            $this->assertSame('core::roles.errors.role_not_assignable', $exception->translationKey());
            $this->assertSame(403, $exception->statusCode());
        }

        $this->assertNotNull(Role::query()->find($senior->id));
        $this->assertEqualsCanonicalizing(['core.roles.view', 'core.settings.manage'], $senior->fresh()?->permissions()->pluck('name')->all());

        $service->delete($owner, $senior);

        $this->assertNull(Role::query()->find($senior->id));
    }
}
