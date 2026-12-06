<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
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
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_over_http(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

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
}
