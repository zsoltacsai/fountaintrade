<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Models\User;
use App\Modules\ModuleManager;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.invitations');
        $this->enableFeature('core.members');
        $this->enableFeature('core.tenant-settings');
        $this->enableFeature('core.audit-log');
        $this->enableFeature('core.privacy-requests');
    }

    public function test_the_matrix_lists_every_declared_permission_and_every_system_role(): void
    {
        $matrix = PermissionMatrix::fromDocument();

        $this->assertSame($this->app->make(PermissionCatalog::class)->names(), $matrix->permissions());

        foreach ($matrix->cells as $permission => $roles) {
            $this->assertSame(SystemRole::names(), array_keys($roles), "Matrix row [{$permission}] must have one column per system role.");
        }
    }

    public function test_every_module_with_permissions_has_a_matrix_section_and_an_http_matrix_test(): void
    {
        $document = (string) file_get_contents(PermissionMatrix::path());
        $modules = $this->app->make(ModuleManager::class)->all();
        $catalog = $this->app->make(PermissionCatalog::class);
        $covered = [];

        foreach ($catalog->active() as $permission) {
            $covered[$permission->module] = true;
        }

        $this->assertNotSame([], $covered);

        foreach (array_keys($covered) as $module) {
            $this->assertMatchesRegularExpression(
                '/^## '.preg_quote($module, '/').'$/m',
                $document,
                "Module [{$module}] declares permissions but docs/permissions.md has no \"## {$module}\" section.",
            );

            $test = $modules[$module]->path.'/tests/Authorization/PermissionMatrixTest.php';
            $this->assertFileExists($test, "Module [{$module}] declares permissions but has no HTTP matrix test at [{$test}]; see the ft-permissions skill.");
        }
    }

    public function test_the_matrix_matches_the_declared_default_grants(): void
    {
        $matrix = PermissionMatrix::fromDocument();
        $catalog = $this->app->make(PermissionCatalog::class);

        foreach (SystemRole::cases() as $role) {
            $this->assertSame($catalog->grantsFor($role), $matrix->grantedTo($role->value), "Default grants of [{$role->value}] differ from docs/permissions.md.");
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function coreCells(): iterable
    {
        foreach (PermissionMatrix::fromDocument()->each() as $name => $cell) {
            if (str_starts_with($cell[0], 'core.')) {
                yield $name => $cell;
            }
        }
    }

    #[DataProvider('coreCells')]
    public function test_each_matrix_cell_holds_over_http(string $permission, string $role, bool $allowed): void
    {
        $tenant = Tenant::create(['name' => 'Matrix Store']);
        $this->grantCustomRoles($tenant);
        $actor = $this->memberWithRole($tenant, SystemRole::from($role));
        $this->actAsTenant($tenant);

        $response = $this->probe($permission, $tenant, $actor);
        $status = $response->getStatusCode();

        if ($allowed) {
            $this->assertTrue($status >= 200 && $status < 300, "[{$role}] should be allowed [{$permission}], got {$status}.");
        } else {
            $this->assertContains($status, [403, 404], "[{$role}] should be denied [{$permission}], got {$status}.");
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function probe(string $permission, Tenant $tenant, User $actor): TestResponse
    {
        $this->actingAs($actor);

        return match ($permission) {
            'core.members.view' => $this->getJson(route('core.members.index')),
            'core.members.manage' => $this->putJson(
                route('core.members.role.update', ['member' => $this->memberWithRole($tenant, SystemRole::Accountant)->id]),
                ['role' => SystemRole::Cashier->value],
            ),
            'core.invitations.manage' => $this->getJson(route('core.invitations.index')),
            'core.roles.view' => $this->getJson(route('core.roles.index')),
            'core.roles.manage' => $this->postJson(route('core.roles.store'), ['name' => 'Stock keeper', 'permissions' => []]),
            'core.audit.view' => $this->getJson(route('core.audit.index')),
            'core.privacy.manage' => $this->getJson(route('core.privacy-requests.index')),
            'core.settings.view' => $this->getJson(route('core.tenant-settings.show')),
            'core.settings.manage' => $this->patchJson(route('core.tenant-settings.update'), ['name' => 'Renamed Store', 'locale' => 'hu']),
            default => $this->fail("No HTTP probe for [{$permission}]; add one to PermissionMatrixTest."),
        };
    }
}
