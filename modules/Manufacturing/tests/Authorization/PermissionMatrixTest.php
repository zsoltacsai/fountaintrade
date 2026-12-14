<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Authorization;

use Closure;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Orders\AssemblyService;
use FountainTrade\Manufacturing\Orders\CompletionInput;
use FountainTrade\Manufacturing\Orders\CompletionWriter;
use FountainTrade\Manufacturing\Orders\OrderInput;
use FountainTrade\Manufacturing\Orders\ProductionOrderWriter;
use FountainTrade\Manufacturing\Orders\ReversalWriter;
use FountainTrade\Manufacturing\Services\BomInput;
use FountainTrade\Manufacturing\Services\BomLineInput;
use FountainTrade\Manufacturing\Services\BomWriter;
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
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $calls = $this->serviceCalls($tenantId, $cashier->id);
        $this->actingAs($cashier);

        $this->assertEveryCallIsRefused($calls);
    }

    public function test_the_services_refuse_a_guest_caller(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $calls = $this->serviceCalls($tenantId, null);

        $this->assertEveryCallIsRefused($calls);
    }

    /**
     * @param  array<string, Closure(): mixed>  $calls
     */
    private function assertEveryCallIsRefused(array $calls): void
    {
        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("{$name} was accepted without the permission.");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, DB::table('manufacturing_orders')->count());
        $this->assertSame(0, DB::table('manufacturing_boms')->count());
        $this->assertSame(0, DB::table('manufacturing_completions')->count());
    }

    /**
     * @return array<string, Closure(): mixed>
     */
    private function serviceCalls(int $tenantId, ?int $actorId): array
    {
        $this->enableFeature('manufacturing.boms');
        $this->enableFeature('manufacturing.orders');
        $this->actAsTenant($tenantId);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, 'BREAD', 'finished_good');
        $orders = $this->app->make(ProductionOrderWriter::class);
        $boms = $this->app->make(BomWriter::class);
        $bomInput = new BomInput($productId, '1', BomFulfilment::MakeToStock, lines: [new BomLineInput($productId, '1')]);
        $orderInput = new OrderInput($productId, $locationId, '1');
        $bom = new Bom;
        $order = new ProductionOrder;

        return [
            'BomWriter::create' => fn () => $boms->create($bomInput, $actorId),
            'BomWriter::update' => fn () => $boms->update($bom, $bomInput, $actorId),
            'BomWriter::appendLine' => fn () => $boms->appendLine($bom, new BomLineInput($productId, '1'), $actorId),
            'BomWriter::removeLine' => fn () => $boms->removeLine($bom, 1, false, $actorId),
            'BomWriter::newVersion' => fn () => $boms->newVersion($bom, $actorId),
            'BomWriter::activate' => fn () => $boms->activate($bom, $actorId),
            'BomWriter::archive' => fn () => $boms->archive($bom, $actorId),
            'BomWriter::delete' => fn () => $boms->delete($bom, $actorId),
            'ProductionOrderWriter::create' => fn () => $orders->create($orderInput, $actorId),
            'ProductionOrderWriter::update' => fn () => $orders->update($order, $orderInput, $actorId),
            'ProductionOrderWriter::release' => fn () => $orders->release($order, $actorId),
            'ProductionOrderWriter::start' => fn () => $orders->start($order, $actorId),
            'ProductionOrderWriter::close' => fn () => $orders->close($order, 'Reason', $actorId),
            'ProductionOrderWriter::cancel' => fn () => $orders->cancel($order, 'Reason', $actorId),
            'CompletionWriter::complete' => fn () => $this->app->make(CompletionWriter::class)->complete($order, new CompletionInput('deny-complete-1', '1'), $actorId),
            'ReversalWriter::reverse' => fn () => $this->app->make(ReversalWriter::class)->reverse($order, new Completion, 'deny-reverse-1', 'Reason', $actorId),
            'AssemblyService::assemble' => fn () => $this->app->make(AssemblyService::class)->assemble($orderInput, 'assemble-deny-1', null, null, $actorId),
            'SettingsStore::update' => fn () => $this->app->make(SettingsStore::class)->update(ManufacturingSettingsData::defaults(), $actorId),
        ];
    }
}
