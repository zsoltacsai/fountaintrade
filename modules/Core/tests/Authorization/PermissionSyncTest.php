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
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionSyncTest extends TestCase
{
    use RefreshDatabase;

    private ?string $manifestPath = null;

    protected function tearDown(): void
    {
        if ($this->manifestPath !== null) {
            File::delete($this->manifestPath);
        }

        parent::tearDown();
    }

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
        $this->assertContains('core.reports.view', $this->grants('accountant'));
    }

    public function test_a_retired_permission_is_neither_created_nor_granted_by_the_sync(): void
    {
        $this->app->make(PermissionCatalog::class)->define(new ModulePermission('core.reports.view', 'core', '', ['manager'], '2.0.1'));

        $result = $this->app->make(PermissionSynchronizer::class)->sync();

        $this->assertSame([], $result->createdPermissions);
        $this->assertFalse(Permission::query()->where('name', 'core.reports.view')->exists());
        $this->assertNotContains('core.reports.view', $this->app->make(PermissionCatalog::class)->names());
    }

    public function test_prune_removes_only_marked_permissions_whose_rollback_window_is_over(): void
    {
        $this->releaseManifest(['2.0.0', '2.0.1', '2.0.2', '2.0.3']);
        $catalog = $this->app->make(PermissionCatalog::class);
        $catalog->define(new ModulePermission('core.expired.view', 'core', '', [], '2.0.1'));
        $catalog->define(new ModulePermission('core.recent.view', 'core', '', [], '2.0.2'));
        $catalog->define(new ModulePermission('core.unknown-release.view', 'core', '', [], '1.9.0'));
        $this->storeGrantedToManager(['core.expired.view', 'core.recent.view', 'core.unknown-release.view', 'core.undeclared.view']);

        $this->command('ft:permissions:prune', ['--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('pruned: 1, deferred: 2, unmarked: 1')
            ->assertSuccessful();

        $this->assertFalse(Permission::query()->where('name', 'core.expired.view')->exists());
        $this->assertNotContains('core.expired.view', $this->grants('manager'));
        $this->assertContains('core.recent.view', $this->grants('manager'));
        $this->assertContains('core.unknown-release.view', $this->grants('manager'));
        $this->assertContains('core.undeclared.view', $this->grants('manager'));
        $this->assertSame($catalog->names(), array_values(array_intersect($catalog->names(), Permission::query()->orderBy('name')->pluck('name')->all())));
    }

    public function test_prune_keeps_a_marked_permission_while_the_rollback_target_predates_the_marking(): void
    {
        $this->releaseManifest(['2.0.0', '2.0.1', '2.0.2', '2.0.3']);
        $this->app->make(PermissionCatalog::class)->define(new ModulePermission('core.expired.view', 'core', '', [], '2.0.1'));
        $this->storeGrantedToManager(['core.expired.view']);

        $this->command('ft:permissions:prune', ['--installed' => '2.0.3', '--rollback-target' => '2.0.1'])
            ->expectsOutputToContain('pruned: 0, deferred: 1, unmarked: 0')
            ->assertSuccessful();

        $this->assertContains('core.expired.view', $this->grants('manager'));
    }

    public function test_prune_without_release_versions_is_refused_and_all_is_refused_in_production(): void
    {
        $this->command('ft:permissions:prune')
            ->expectsOutputToContain('needs --installed and --rollback-target')
            ->assertExitCode(2);

        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->command('ft:permissions:prune', ['--all' => true])
            ->expectsOutputToContain('--all is not allowed in production')
            ->assertExitCode(2);
    }

    public function test_prune_all_outside_production_ignores_the_window_but_still_keeps_unmarked_permissions(): void
    {
        $this->app->make(PermissionCatalog::class)->define(new ModulePermission('core.recent.view', 'core', '', [], '2.0.2'));
        $this->storeGrantedToManager(['core.recent.view', 'core.undeclared.view']);

        $this->command('ft:permissions:prune', ['--all' => true])
            ->expectsOutputToContain('pruned: 1, deferred: 0, unmarked: 1')
            ->assertSuccessful();

        $this->assertNotContains('core.recent.view', $this->grants('manager'));
        $this->assertContains('core.undeclared.view', $this->grants('manager'));
    }

    public function test_the_contract_phase_runs_the_prune_with_the_release_versions(): void
    {
        $this->releaseManifest(['2.0.0', '2.0.1', '2.0.2', '2.0.3']);
        $this->app->make(PermissionCatalog::class)->define(new ModulePermission('core.expired.view', 'core', '', [], '2.0.1'));
        $this->storeGrantedToManager(['core.expired.view']);

        $this->assertContains('ft:permissions:prune', config('deploy.contract_commands'));

        $this->command('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('Contract step: ft:permissions:prune')
            ->assertSuccessful();

        $this->assertFalse(Permission::query()->where('name', 'core.expired.view')->exists());
    }

    public function test_the_contract_check_mode_prunes_nothing(): void
    {
        $this->releaseManifest(['2.0.0', '2.0.1', '2.0.2', '2.0.3']);
        $this->app->make(PermissionCatalog::class)->define(new ModulePermission('core.expired.view', 'core', '', [], '2.0.1'));
        $this->storeGrantedToManager(['core.expired.view']);

        $this->command('ft:migrate', ['--contract' => true, '--check' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->doesntExpectOutputToContain('Contract step')
            ->assertSuccessful();

        $this->assertTrue(Permission::query()->where('name', 'core.expired.view')->exists());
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

    /**
     * @param  list<string>  $releases
     */
    private function releaseManifest(array $releases): void
    {
        $this->manifestPath = storage_path('framework/testing/release-manifest-'.Str::random(8).'.json');
        File::ensureDirectoryExists(dirname($this->manifestPath));
        File::put($this->manifestPath, (string) json_encode(['releases' => $releases]));
        config(['deploy.release_manifest' => $this->manifestPath]);
    }

    /**
     * @param  list<string>  $names
     */
    private function storeGrantedToManager(array $names): void
    {
        $manager = Role::query()->system()->where('name', 'manager')->firstOrFail();

        foreach ($names as $name) {
            $permission = Permission::query()->create(['name' => $name, 'guard_name' => 'web']);
            DB::table('core_role_has_permissions')->insert(['role_id' => $manager->id, 'permission_id' => $permission->id]);
        }
    }
}
