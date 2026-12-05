<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Models\User;
use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Authorization\RoleAssignmentException;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantUser;
use FountainTrade\Core\Tenancy\TenantSelector;
use FountainTrade\Core\Tests\Authorization\Fixtures\PermissionRecordingJob;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TenantPermissionIsolationTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->enableFeature('core.tenant-settings');
        $this->tenantA = Tenant::create(['name' => 'Tenant A']);
        $this->grantCustomRoles($this->tenantA);
        $this->tenantB = Tenant::create(['name' => 'Tenant B']);
        PermissionRecordingJob::$observations = [];
    }

    public function test_a_role_in_tenant_a_grants_nothing_in_tenant_b_over_http(): void
    {
        $manager = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $manager, SystemRole::Cashier);

        $this->actAsTenant($this->tenantA);
        $this->actingAs($manager)->getJson(route('core.members.index'))->assertOk();
        $this->actingAs($manager)->getJson(route('core.tenant-settings.show'))->assertOk()->assertJsonPath('tenant.name', 'Tenant A');

        $this->actAsTenant($this->tenantB);
        $this->actingAs($manager)->getJson(route('core.members.index'))->assertForbidden();
        $this->actingAs($manager)->getJson(route('core.tenant-settings.show'))->assertForbidden();
    }

    public function test_a_session_pointing_to_a_foreign_tenant_falls_back_to_the_own_tenant(): void
    {
        $owner = $this->memberWithRole($this->tenantA, SystemRole::Owner);

        $this->actAsTenant($this->tenantB);

        $this->assertSame([], $this->app->make(TenantPermissions::class)->permissionsFor($owner));
        $this->actingAs($owner)
            ->getJson(route('core.tenant-settings.show'))
            ->assertOk()
            ->assertJsonPath('tenant.id', $this->tenantA->id)
            ->assertDontSee('Tenant B');
        $this->assertSame($this->tenantA->id, session(TenantSelector::SESSION_KEY)['tenant_id'] ?? null);
    }

    public function test_a_suspended_membership_keeps_its_role_but_grants_nothing(): void
    {
        $manager = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        TenantUser::query()->where('tenant_id', $this->tenantA->id)->where('user_id', $manager->id)
            ->update(['status' => TenantMembershipStatus::Suspended->value]);

        $this->actAsTenant($this->tenantA);

        $this->assertSame([], $this->app->make(TenantPermissions::class)->permissionsFor($manager));
        $this->actingAs($manager)->getJson(route('core.members.index'))->assertConflict();
    }

    public function test_the_member_list_only_contains_the_current_tenant(): void
    {
        $ownerA = $this->memberWithRole($this->tenantA, SystemRole::Owner);
        $memberB = $this->memberWithRole($this->tenantB, SystemRole::Manager);

        $this->actAsTenant($this->tenantA);

        $this->actingAs($ownerA)
            ->getJson(route('core.members.index'))
            ->assertOk()
            ->assertJsonCount(1, 'members')
            ->assertJsonPath('members.0.id', $ownerA->id)
            ->assertDontSee($memberB->email);

        $this->actingAs($ownerA)
            ->putJson(route('core.members.role.update', ['member' => $memberB->id]), ['role' => 'cashier'])
            ->assertNotFound();
        $this->actingAs($ownerA)
            ->deleteJson(route('core.members.destroy', ['member' => $memberB->id]))
            ->assertNotFound();

        $this->actAsTenant($this->tenantB);
        $this->assertSame(['manager'], $this->app->make(TenantPermissions::class)->rolesFor($memberB));
    }

    public function test_a_custom_role_is_invisible_and_unusable_in_another_tenant(): void
    {
        $ownerA = $this->memberWithRole($this->tenantA, SystemRole::Owner);
        $ownerB = $this->memberWithRole($this->tenantB, SystemRole::Owner);
        $memberB = $this->memberWithRole($this->tenantB, SystemRole::Cashier);

        $this->actAsTenant($this->tenantA);
        $customRole = $this->app->make(CustomRoleService::class)->create($ownerA, 'Stock keeper', ['core.members.view']);

        $this->actAsTenant($this->tenantB);

        $this->actingAs($ownerB)
            ->getJson(route('core.roles.index'))
            ->assertOk()
            ->assertJsonCount(count(SystemRole::cases()), 'roles')
            ->assertDontSee('Stock keeper');

        $this->actingAs($ownerB)
            ->putJson(route('core.members.role.update', ['member' => $memberB->id]), ['role' => 'Stock keeper'])
            ->assertUnprocessable();
        $this->actingAs($ownerB)
            ->putJson(route('core.roles.update', ['role' => $customRole->id]), ['name' => 'Hijacked', 'permissions' => []])
            ->assertUnprocessable();
        $this->actingAs($ownerB)
            ->deleteJson(route('core.roles.destroy', ['role' => $customRole->id]))
            ->assertUnprocessable();

        $this->assertSame('Stock keeper', $customRole->fresh()?->name);

        DB::table('core_model_has_roles')->insert([
            'tenant_id' => $this->tenantB->id,
            'role_id' => $customRole->id,
            'model_type' => $memberB->getMorphClass(),
            'model_id' => $memberB->id,
        ]);
        $this->app->make(TenantPermissions::class)->forget();

        $this->assertSame($this->app->make(PermissionCatalog::class)->grantsFor(SystemRole::Cashier), $this->app->make(TenantPermissions::class)->permissionsFor($memberB));
        $this->assertSame(['cashier'], $this->app->make(TenantPermissions::class)->rolesFor($memberB));
    }

    public function test_the_inertia_props_carry_only_the_current_tenant_permissions(): void
    {
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Accountant);
        $catalog = $this->app->make(PermissionCatalog::class);

        $this->actAsTenant($this->tenantA);
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', $catalog->grantsFor(SystemRole::Manager)));

        $this->actAsTenant($this->tenantB);
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', $catalog->grantsFor(SystemRole::Accountant)));

        $this->withSession([TenantSelector::SESSION_KEY => null]);
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('core.tenants.index'));
        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', [])->where('tenancy.current', null));
    }

    public function test_an_accountant_can_be_a_member_of_several_tenants(): void
    {
        $accountant = $this->memberWithRole($this->tenantA, SystemRole::Accountant);
        $this->joinTenant($this->tenantB, $accountant, SystemRole::Accountant);

        foreach ([$this->tenantA, $this->tenantB] as $tenant) {
            $this->actAsTenant($tenant);
            $this->actingAs($accountant)
                ->getJson(route('core.tenant-settings.show'))
                ->assertOk()
                ->assertJsonPath('tenant.id', $tenant->id);
            $this->actingAs($accountant)
                ->patchJson(route('core.tenant-settings.update'), ['name' => 'Changed'])
                ->assertForbidden();
        }
    }

    public function test_a_queued_job_checks_permissions_in_the_dispatching_tenant(): void
    {
        config(['queue.default' => 'database']);

        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Cashier);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($this->tenantA->id, static function () use ($user): void {
            PermissionRecordingJob::dispatch($user->id);
        });
        $context->runAs($this->tenantB->id, static function () use ($user): void {
            PermissionRecordingJob::dispatch($user->id);
        });
        $context->runAs($this->tenantA->id, fn () => $this->app->make(TenantRoleManager::class)->assign($user, $this->app->make(TenantRoleManager::class)->role('cashier')));

        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);
        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);

        $cashierPermissions = $this->app->make(PermissionCatalog::class)->grantsFor(SystemRole::Cashier);

        $this->assertSame([
            ['tenant_id' => (string) $this->tenantA->id, 'permissions' => $cashierPermissions, 'can_view_members' => false],
            ['tenant_id' => (string) $this->tenantB->id, 'permissions' => $cashierPermissions, 'can_view_members' => false],
        ], PermissionRecordingJob::observations());

        PermissionRecordingJob::$observations = [];
        $context->runAs($this->tenantA->id, fn () => $this->app->make(TenantRoleManager::class)->assign($user, $this->app->make(TenantRoleManager::class)->role('manager')));
        $context->runAs($this->tenantA->id, static function () use ($user): void {
            PermissionRecordingJob::dispatch($user->id);
        });
        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);

        $this->assertSame((string) $this->tenantA->id, PermissionRecordingJob::observations()[0]['tenant_id']);
        $this->assertTrue(PermissionRecordingJob::observations()[0]['can_view_members']);
    }

    public function test_a_console_loop_over_tenants_resolves_each_tenant_separately(): void
    {
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Accountant);
        $permissions = $this->app->make(TenantPermissions::class);
        $seen = [];

        $this->app->make(ManagesTenantContext::class)->forEachTenant(function (string $tenantId) use ($permissions, $user, &$seen): void {
            $seen[$tenantId] = [$permissions->rolesFor($user), $permissions->allows($user, 'core.members.view')];
        });

        $this->assertSame([
            (string) $this->tenantA->id => [['manager'], true],
            (string) $this->tenantB->id => [['accountant'], false],
        ], $seen);
    }

    public function test_role_management_needs_a_tenant_context(): void
    {
        $this->expectException(MissingTenantContext::class);

        $this->app->make(TenantRoleManager::class)->members();
    }

    public function test_without_a_tenant_context_nobody_has_tenant_permissions(): void
    {
        $owner = $this->memberWithRole($this->tenantA, SystemRole::Owner);

        $this->assertSame([], $this->app->make(TenantPermissions::class)->permissionsFor($owner));
        $this->assertFalse($owner->can('core.members.view'));
        $this->assertFalse(User::factory()->create()->can('core.members.view'));
    }

    public function test_an_unknown_role_name_is_rejected(): void
    {
        $this->actAsTenant($this->tenantA);

        $this->expectExceptionObject(RoleAssignmentException::unknownRole());

        $this->app->make(TenantRoleManager::class)->role('superuser');
    }
}
