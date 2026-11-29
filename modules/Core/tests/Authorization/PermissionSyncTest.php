<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Modules\ModulePermission;
use FountainTrade\Core\Authorization\InvalidPermissionDeclaration;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Authorization\PermissionSynchronizer;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Models\Permission;
use FountainTrade\Core\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sync_creates_the_system_roles_with_the_declared_grants(): void
    {
        $catalog = $this->app->make(PermissionCatalog::class);

        $this->assertSame(SystemRole::names(), Role::query()->system()->orderBy('id')->pluck('name')->all());
        $this->assertSame($catalog->names(), Permission::query()->orderBy('name')->pluck('name')->all());

        foreach (SystemRole::cases() as $role) {
            $this->assertSame($catalog->grantsFor($role), $this->grants($role->value), "Grants of [{$role->value}]");
        }

        $this->assertSame($catalog->names(), $this->grants('owner'));
    }

    public function test_the_sync_is_idempotent(): void
    {
        $before = $this->snapshot();

        $this->command('ft:permissions:sync')
            ->expectsOutputToContain('Permissions already up to date.')
            ->assertSuccessful();

        $this->assertEquals($before, $this->snapshot());
    }

    public function test_a_new_declaration_is_added_without_touching_anything_else(): void
    {
        $this->app->make(PermissionCatalog::class)->define(new ModulePermission('core.reports.view', 'core', 'Reports', ['manager', 'accountant']));

        $result = $this->app->make(PermissionSynchronizer::class)->sync();

        $this->assertSame(['core.reports.view'], $result->createdPermissions);
        $this->assertSame(['accountant:core.reports.view', 'manager:core.reports.view', 'owner:core.reports.view'], $result->granted);
        $this->assertSame([], $result->revoked);
        $this->assertContains('core.reports.view', $this->grants('accountant'));
    }

    public function test_an_undeclared_permission_stays_until_it_is_pruned(): void
    {
        $legacy = Permission::query()->create(['name' => 'core.legacy.view', 'guard_name' => 'web']);
        $manager = Role::query()->system()->where('name', 'manager')->firstOrFail();
        DB::table('core_role_has_permissions')->insert(['role_id' => $manager->id, 'permission_id' => $legacy->id]);

        $this->command('ft:permissions:sync')->assertSuccessful();

        $this->assertContains('core.legacy.view', $this->grants('manager'));

        $this->command('ft:permissions:sync', ['--prune' => true])->assertSuccessful();

        $this->assertNotContains('core.legacy.view', $this->grants('manager'));
        $this->assertFalse(Permission::query()->where('name', 'core.legacy.view')->exists());
    }

    public function test_prune_needs_force_in_production(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->command('ft:permissions:sync', ['--prune' => true])
            ->expectsOutputToContain('needs --force')
            ->assertFailed();

        $this->command('ft:permissions:sync', ['--prune' => true, '--force' => true])->assertSuccessful();
    }

    /**
     * @return iterable<string, array{ModulePermission, string}>
     */
    public static function invalidDeclarations(): iterable
    {
        yield 'unknown role' => [new ModulePermission('core.reports.view', 'core', '', ['auditor']), 'unknown system role [auditor]'];
        yield 'owner listed' => [new ModulePermission('core.reports.view', 'core', '', ['owner']), 'the owner always holds every permission'];
        yield 'accountant on a write permission' => [new ModulePermission('core.reports.manage', 'core', '', ['accountant']), 'read-only role [accountant]'];
    }

    #[DataProvider('invalidDeclarations')]
    public function test_invalid_declarations_are_rejected(ModulePermission $permission, string $message): void
    {
        $this->expectException(InvalidPermissionDeclaration::class);
        $this->expectExceptionMessage($message);

        $this->app->make(PermissionCatalog::class)->define($permission);
    }

    public function test_the_accountant_may_receive_export_permissions(): void
    {
        $this->app->make(PermissionCatalog::class)->define(new ModulePermission('core.reports.export', 'core', '', ['accountant']));

        $this->assertContains('core.reports.export', $this->app->make(PermissionCatalog::class)->grantsFor(SystemRole::Accountant));
    }

    /**
     * @return list<string>
     */
    private function grants(string $role): array
    {
        /** @var list<string> $names */
        $names = DB::table('core_role_has_permissions')
            ->join('core_roles', 'core_roles.id', '=', 'core_role_has_permissions.role_id')
            ->join('core_permissions', 'core_permissions.id', '=', 'core_role_has_permissions.permission_id')
            ->whereNull('core_roles.tenant_id')
            ->where('core_roles.name', $role)
            ->orderBy('core_permissions.name')
            ->pluck('core_permissions.name')
            ->all();

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'permissions' => DB::table('core_permissions')->orderBy('id')->get(['id', 'name'])->toArray(),
            'roles' => DB::table('core_roles')->orderBy('id')->get(['id', 'name', 'tenant_id'])->toArray(),
            'grants' => DB::table('core_role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
