<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseConcurrencyRetryTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithPurchasingTenants;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The concurrency test needs a MariaDB or MySQL server.');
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

    public function test_a_standalone_receipt_survives_a_stock_level_changed_by_another_connection_mid_transaction(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'first-key-0001']))
            ->assertCreated();

        $this->changeOnceBefore(['inventory_locations', 'for update'], 'update inventory_stock_levels set quantity = quantity - 1 where tenant_id = ?', [$tenantId]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'second-key-0002']))
            ->assertCreated()
            ->assertJsonPath('replayed', false);

        $this->assertSame(2, Receipt::withoutTenantScope()->count());
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => '3.000']);
        $this->assertSame(2, DB::table('inventory_stock_movements')->where('reason', 'receipt')->count());
    }

    public function test_an_order_receipt_survives_a_stock_level_changed_by_another_connection_mid_transaction(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'first-key-0001']))
            ->assertCreated();
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->assertCreated()
            ->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->value('id');

        $this->changeOnceBefore(['inventory_locations', 'for update'], 'update inventory_stock_levels set quantity = quantity - 1 where tenant_id = ?', [$tenantId]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'order-key-0001',
                'lines' => [['order_line_id' => $lineId, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 'partially_received');

        $this->assertSame('1.000', (string) OrderLine::withoutTenantScope()->whereKey($lineId)->value('received_quantity'));
        $this->assertSame(1, Receipt::withoutTenantScope()->where('order_id', $orderId)->count());
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => '2.000']);
    }

    public function test_creating_an_order_survives_the_number_sequence_changed_by_another_connection_mid_transaction(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->assertCreated();

        $this->changeOnceBefore(['purchasing_order_sequences', 'insert'], 'update purchasing_order_sequences set next_number = next_number + 1 where tenant_id = ?', [$tenantId]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->assertCreated();

        $this->assertSame([1, 3], Order::withoutTenantScope()->orderBy('number')->pluck('number')->all());
        $this->assertSame(4, (int) DB::table('purchasing_order_sequences')->where('tenant_id', $tenantId)->value('next_number'));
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
     * @param  list<string>  $fragments
     * @param  list<mixed>  $bindings
     */
    private function changeOnceBefore(array $fragments, string $statement, array $bindings): void
    {
        $done = false;

        DB::connection()->beforeExecuting(static function (string $sql) use (&$done, $fragments, $statement, $bindings): void {
            if ($done) {
                return;
            }

            foreach ($fragments as $fragment) {
                if (! str_contains(strtolower($sql), $fragment)) {
                    return;
                }
            }

            $done = true;
            DB::connection('second')->update($statement, $bindings);
        });
    }
}
