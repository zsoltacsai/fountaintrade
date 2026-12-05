<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\TenantPermissionResolver;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Permission;
use FountainTrade\Core\Models\Role;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class PermissionTeamAndCacheTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    public function test_the_container_resolves_the_authorization_contracts(): void
    {
        $this->assertInstanceOf(TenantPermissionResolver::class, $this->app->make(TenantPermissions::class));
        $this->assertInstanceOf(PlatformAdministration::class, $this->app->make(PlatformAdministration::class));
        $this->assertSame('platform', PlatformAdministration::GUARD);
        $this->assertNotSame(PlatformAdministration::GUARD, TenantPermissions::GUARD);
    }

    public function test_nobody_is_a_platform_administrator_until_the_admin_module_binds_one(): void
    {
        $owner = $this->memberWithRole(Tenant::create(['name' => 'Store']), SystemRole::Owner);

        $this->assertFalse($this->app->make(PlatformAdministration::class)->isAdministrator($owner));
    }

    public function test_the_spatie_team_follows_the_tenant_context(): void
    {
        $registrar = $this->app->make(PermissionRegistrar::class);
        $context = $this->app->make(ManagesTenantContext::class);
        $tenant = Tenant::create(['name' => 'Team Store']);

        $this->assertTrue($registrar->teams);
        $this->assertNull($registrar->getPermissionsTeamId());

        $context->runAs($tenant->id, function () use ($registrar, $tenant): void {
            $this->assertSame($tenant->id, $registrar->getPermissionsTeamId());
            $registrar->setPermissionsTeamId($tenant->id);
        });

        $this->assertNull($registrar->getPermissionsTeamId());
        $registrar->setPermissionsTeamId(null);

        $this->expectException(LogicException::class);
        $registrar->setPermissionsTeamId($tenant->id);
    }

    public function test_spatie_role_lookup_sees_system_roles_and_only_the_current_tenants_custom_roles(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $this->grantCustomRoles($tenantA);
        $owner = $this->memberWithRole($tenantA, SystemRole::Owner);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($tenantA->id, fn () => $this->app->make(CustomRoleService::class)->create($owner, 'Stock keeper', []));

        $context->runAs($tenantA->id, function (): void {
            $this->assertSame('Stock keeper', Role::findByName('Stock keeper')->name);
            $this->assertSame('manager', Role::findByName('manager')->name);
        });

        $context->runAs($tenantB->id, function (): void {
            $this->assertSame('manager', Role::findByName('manager')->name);
            $this->expectException(RoleDoesNotExist::class);
            Role::findByName('Stock keeper');
        });
    }

    public function test_a_role_change_flushes_the_shared_catalog_cache_seen_by_the_other_colour(): void
    {
        $tenant = Tenant::create(['name' => 'Blue Green Store']);
        $this->grantCustomRoles($tenant);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $cache = $this->app->make('cache')->store();
        $key = (string) config('permission.cache.key');

        $this->assertSame('core:permissions:catalog:v1', $key);

        $otherColour = new PermissionRegistrar($this->app->make('cache'));
        $otherColour->getPermissions();
        $this->assertTrue($cache->has($key));

        $this->actAsTenant($tenant);
        $role = $this->app->make(CustomRoleService::class)->create($owner, 'Viewer', ['core.members.view']);

        $this->assertFalse($cache->has($key));

        $otherColour->clearPermissionsCollection();
        $this->assertContains($role->id, $this->cachedRoleIds($otherColour, 'core.members.view'));

        $this->app->make(CustomRoleService::class)->update($owner, $role, 'Viewer', []);

        $this->assertFalse($cache->has($key));
        $otherColour->clearPermissionsCollection();
        $this->assertNotContains($role->id, $this->cachedRoleIds($otherColour, 'core.members.view'));
    }

    /**
     * @return list<int>
     */
    private function cachedRoleIds(PermissionRegistrar $registrar, string $permission): array
    {
        $model = $registrar->getPermissions(['name' => $permission, 'guard_name' => 'web'])->first();
        $this->assertInstanceOf(Permission::class, $model);

        /** @var list<int> $ids */
        $ids = $model->roles->modelKeys();

        return $ids;
    }

    public function test_the_permission_memo_is_per_tenant_and_per_user(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);
        $user = $this->memberWithRole($tenantA, SystemRole::Owner);
        $this->joinTenant($tenantB, $user, SystemRole::Cashier);
        $other = $this->memberWithRole($tenantA, SystemRole::Cashier);
        $permissions = $this->app->make(TenantPermissions::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->set($tenantA->id);
        $this->assertTrue($permissions->allows($user, 'core.roles.manage'));
        $this->assertFalse($permissions->allows($other, 'core.roles.manage'));

        $context->set($tenantB->id);
        $this->assertFalse($permissions->allows($user, 'core.roles.manage'));

        $context->set($tenantA->id);
        $this->assertTrue($permissions->allows($user, 'core.roles.manage'));
        $this->assertFalse($permissions->allows($user, 'core.unknown.permission'));
        $this->assertFalse($permissions->defined('core.unknown.permission'));
    }
}
