<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
    }

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        foreach ([
            [SystemRole::Owner, true],
            [SystemRole::Manager, true],
            [SystemRole::Cashier, false],
            [SystemRole::Accountant, false],
        ] as [$role, $allowed]) {
            yield "import.view {$role->value}" => ['import.view', $role, $allowed];
            yield "import.run {$role->value}" => ['import.run', $role, $allowed];
            yield "import.undo {$role->value}" => ['import.undo', $role, $allowed];
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        if ($permission === 'import.undo') {
            $this->assertSame($allowed, $this->app->make(TenantPermissions::class)->allows($user, 'import.undo'), "[{$role->value}] [{$permission}]");

            return;
        }

        $response = $permission === 'import.view'
            ? $this->actingAs($user)->getJson(route('import.index'))
            : $this->uploadCsv($user, "name\nMatrix customer\n");

        if ($allowed) {
            $this->assertContains($response->getStatusCode(), [200, 201], "[{$role->value}] should be allowed [{$permission}].");
        } else {
            $response->assertForbidden();
        }
    }

    public function test_import_run_without_the_target_permission_is_forbidden(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Owner, 'premium');
        $this->actAsTenant($tenantId);

        $member = $this->memberOf($tenantId, $this->customRoleId($tenantId, 'Importer', ['import.view', 'import.run']));

        $this->actingAs($member)->getJson(route('import.index'))
            ->assertOk()
            ->assertJsonCount(0, 'targets');

        $this->uploadCsv($member, "name\nNo target permission\n")->assertForbidden();
        $this->actingAs($member)->get(route('import.sample', ['target' => 'customers']))->assertForbidden();
    }

    public function test_the_import_pages_are_hidden_while_the_feature_flag_is_off(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Owner);
        $this->actAsTenant($tenantId);
        $this->disableFeature('import.customers');

        $this->actingAs($user)->getJson(route('import.index'))->assertNotFound();
        $this->uploadCsv($user, "name\nHidden\n")->assertNotFound();
    }

    public function test_a_single_active_target_flag_keeps_the_pages_and_hides_only_the_other_target(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Owner, 'premium');
        $this->actAsTenant($tenantId);
        $this->enableFeature('import.suppliers');
        $this->disableFeature('import.customers');

        $this->actingAs($user)->getJson(route('import.index'))
            ->assertOk()
            ->assertJsonCount(1, 'targets')
            ->assertJsonPath('targets.0.key', 'suppliers');
        $this->uploadCsv($user, "name\nHidden customer\n")->assertNotFound();
        $this->uploadCsv($user, "name\nShown supplier\n", 'suppliers.csv', 'suppliers')->assertCreated();
    }

    public function test_the_supplier_target_needs_the_purchasing_module_and_its_permission(): void
    {
        $this->enableFeature('import.suppliers');
        [$startTenant, $startOwner] = $this->tenantWithMember(SystemRole::Owner, 'start');
        $this->actAsTenant($startTenant);

        $this->actingAs($startOwner)->getJson(route('import.index'))->assertOk()->assertJsonMissing(['key' => 'suppliers']);
        $this->uploadCsv($startOwner, "name\nNo purchasing\n", 'suppliers.csv', 'suppliers')->assertForbidden();

        [$tenantId] = $this->tenantWithMember(SystemRole::Owner, 'business');
        $this->actAsTenant($tenantId);
        $importer = $this->memberOf($tenantId, $this->customRoleId($tenantId, 'Importer', ['import.view', 'import.run', 'customers.manage']));

        $this->actingAs($importer)->getJson(route('import.index'))->assertOk()->assertJsonCount(1, 'targets')->assertJsonPath('targets.0.key', 'customers');
        $this->uploadCsv($importer, "name\nNo purchasing permission\n", 'suppliers.csv', 'suppliers')->assertForbidden();
        $this->actingAs($importer)->get(route('import.sample', ['target' => 'suppliers']))->assertForbidden();

        $buyer = $this->memberOf($tenantId, $this->customRoleId($tenantId, 'Buyer', ['import.view', 'import.run', 'purchasing.manage']));
        $this->uploadCsv($buyer, "name\nBuyer supplier\n", 'suppliers.csv', 'suppliers')->assertCreated();
    }
}
