<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Manufacturing\Orders\AssemblyService;
use FountainTrade\Manufacturing\Orders\OrderInput;
use FountainTrade\Manufacturing\Orders\ProductionOrderWriter;
use FountainTrade\Manufacturing\Settings\ManufacturingSettingsData;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private const array MATRIX = [
        'manufacturing.boms.view' => ['owner', 'manager'],
        'manufacturing.boms.manage' => ['owner', 'manager'],
        'manufacturing.orders.view' => ['owner', 'manager', 'accountant'],
        'manufacturing.orders.manage' => ['owner', 'manager'],
        'manufacturing.orders.complete' => ['owner', 'manager'],
        'manufacturing.costs.view' => ['owner', 'manager', 'accountant'],
        'manufacturing.settings.manage' => ['owner'],
    ];

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        foreach (self::MATRIX as $permission => $allowedRoles) {
            foreach (SystemRole::cases() as $role) {
                yield "{$permission} {$role->value}" => [$permission, $role, in_array($role->value, $allowedRoles, true)];
            }
        }
    }

    /**
     * @return iterable<string, array{string, string, SystemRole, bool}>
     */
    public static function httpCells(): iterable
    {
        $routes = [
            'manufacturing.boms.view' => 'manufacturing.boms.index',
            'manufacturing.boms.manage' => 'manufacturing.boms.create',
            'manufacturing.orders.view' => 'manufacturing.orders.index',
            'manufacturing.orders.manage' => 'manufacturing.orders.create',
            'manufacturing.settings.manage' => 'manufacturing.settings.edit',
        ];

        foreach ($routes as $permission => $route) {
            foreach (SystemRole::cases() as $role) {
                yield "{$route} {$role->value}" => [$permission, $route, $role, in_array($role->value, self::MATRIX[$permission], true)];
            }
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds_at_the_gate(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $this->assertSame($allowed, Gate::forUser($user)->allows($permission));
    }

    #[DataProvider('httpCells')]
    public function test_each_permission_cell_holds_over_http(string $permission, string $route, SystemRole $role, bool $allowed): void
    {
        $this->enableFeature('manufacturing.boms');
        $this->enableFeature('manufacturing.orders');
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($user)->getJson(route($route));

        if ($allowed) {
            $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }

    public function test_the_matrix_matches_the_module_manifest(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true, flags: JSON_THROW_ON_ERROR);
        $declared = [];

        foreach ($manifest['permissions'] as $permission => $definition) {
            $declared[$permission] = array_values(array_unique(['owner', ...$definition['roles']]));
        }

        $expected = array_map(static fn (array $roles): array => array_values(array_unique(['owner', ...$roles])), self::MATRIX);
        ksort($declared);
        ksort($expected);

        $this->assertEquals($expected, $declared);
    }

    public function test_the_services_refuse_a_caller_without_the_permission(): void
    {
        $this->enableFeature('manufacturing.boms');
        $this->enableFeature('manufacturing.orders');
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, 'BREAD', 'finished_good');
        $this->actingAs($cashier);

        $calls = [
            fn () => $this->app->make(ProductionOrderWriter::class)->create(new OrderInput($productId, $locationId, '1'), $cashier->id),
            fn () => $this->app->make(AssemblyService::class)->assemble(new OrderInput($productId, $locationId, '1'), 'assemble-deny-1', null, null, $cashier->id),
            fn () => $this->app->make(SettingsStore::class)->update(ManufacturingSettingsData::defaults(), $cashier->id),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('A service call without the permission was accepted.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, DB::table('manufacturing_orders')->count());
    }

    public function test_the_services_refuse_a_guest_caller(): void
    {
        $this->enableFeature('manufacturing.boms');
        $this->enableFeature('manufacturing.orders');
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, 'BREAD', 'finished_good');

        $this->expectException(AuthorizationException::class);

        $this->app->make(ProductionOrderWriter::class)->create(new OrderInput($productId, $locationId, '1'), null);
    }
}
