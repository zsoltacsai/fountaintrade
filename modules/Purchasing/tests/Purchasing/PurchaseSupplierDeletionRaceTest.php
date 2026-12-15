<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseSupplierDeletionRaceTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithPurchasingTenants;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The race test needs a MariaDB or MySQL server.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
        $this->enableFeature('purchasing.orders');
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::purge('second');
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_the_snapshot_isolation_mode_is_on_for_both_connections(): void
    {
        foreach ([DB::connection(), DB::connection('second')] as $connection) {
            $row = $connection->selectOne('select @@innodb_snapshot_isolation as enabled');

            $this->assertNotNull($row);
            $this->assertSame(1, (int) $row->enabled);
        }
    }

    public function test_a_supplier_deleted_by_another_connection_while_an_order_is_created_is_blocked_until_the_order_is_committed(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $blocked = false;

        $this->beforeOnce(['insert into `purchasing_orders`'], function () use ($supplier, &$blocked): void {
            $blocked = $this->blockedOnSecondConnection(
                'delete from purchasing_suppliers where id = ?',
                [$supplier->id],
            );
        });

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->assertCreated();

        $this->assertTrue($blocked);
        $this->assertTrue(Supplier::withoutTenantScope()->whereKey($supplier->id)->exists());
        $this->assertSame($supplier->id, Order::withoutTenantScope()->sole()->supplier_id);
    }

    public function test_an_order_pointed_at_the_supplier_by_another_connection_while_it_is_deleted_is_blocked_until_the_deletion_is_committed(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $other = $this->createSupplier($tenantId, ['name' => 'Other Supplier']);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($other->id, $location))
            ->assertCreated()
            ->json('order.id');
        $blocked = false;

        $this->beforeOnce(['delete from `purchasing_suppliers`'], function () use ($supplier, $orderId, &$blocked): void {
            $blocked = $this->blockedOnSecondConnection(
                'update purchasing_orders set supplier_id = ? where id = ?',
                [$supplier->id, $orderId],
            );
        });

        $this->actingAs($manager)
            ->deleteJson(route('purchasing.suppliers.destroy', ['supplier' => $supplier->id]))
            ->assertOk();

        $this->assertTrue($blocked);
        $this->assertFalse(Supplier::withoutTenantScope()->whereKey($supplier->id)->exists());
        $this->assertSame($other->id, Order::withoutTenantScope()->findOrFail($orderId)->supplier_id);
    }

    /**
     * @return array{0: int, 1: User, 2: int}
     */
    private function readyTenant(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        return [$tenantId, $manager, $location];
    }

    /**
     * @param  list<mixed>  $bindings
     */
    private function blockedOnSecondConnection(string $statement, array $bindings): bool
    {
        $second = DB::connection('second');
        $second->statement('set session innodb_lock_wait_timeout = 1');

        try {
            $second->update($statement, $bindings);
        } catch (QueryException $exception) {
            return str_contains($exception->getMessage(), '1205');
        }

        return false;
    }

    /**
     * @param  list<string>  $fragments
     */
    private function beforeOnce(array $fragments, callable $action): void
    {
        $done = false;

        DB::connection()->beforeExecuting(static function (string $sql) use (&$done, $fragments, $action): void {
            if ($done) {
                return;
            }

            foreach ($fragments as $fragment) {
                if (! str_contains(strtolower($sql), $fragment)) {
                    return;
                }
            }

            $done = true;
            $action();
        });
    }
}
