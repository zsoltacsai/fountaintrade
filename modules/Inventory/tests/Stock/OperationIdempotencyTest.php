<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OperationIdempotencyTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_replayed_manual_movement_returns_the_original_and_books_once(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-1');
        $this->actAsTenant($tenantId);
        $url = route('inventory.stock.movements.store', ['location' => $location->id]);
        $payload = ['product_sku' => 'COF-1', 'reason' => 'receipt', 'quantity' => '5', 'operation_key' => 'form-1'];

        $first = $this->actingAs($manager)->postJson($url, $payload)->assertCreated();
        $second = $this->actingAs($manager)->postJson($url, $payload)->assertOk();

        $this->assertSame($first->json('movement.id'), $second->json('movement.id'));
        $this->assertSame(1, DB::table('inventory_stock_movements')->where('product_id', $productId)->count());
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $productId, 'quantity' => '5.000']);
    }

    public function test_the_same_key_with_different_content_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-1');
        $this->actAsTenant($tenantId);
        $url = route('inventory.stock.movements.store', ['location' => $location->id]);

        $this->actingAs($manager)->postJson($url, ['product_sku' => 'COF-1', 'reason' => 'receipt', 'quantity' => '5', 'operation_key' => 'form-1'])->assertCreated();
        $this->actingAs($manager)->postJson($url, ['product_sku' => 'COF-1', 'reason' => 'receipt', 'quantity' => '6', 'operation_key' => 'form-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('operation_key');

        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $productId, 'quantity' => '5.000']);
    }

    public function test_a_rejected_request_does_not_use_up_its_key(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-1');
        $this->actAsTenant($tenantId);
        $url = route('inventory.stock.movements.store', ['location' => $location->id]);

        $this->actingAs($manager)->postJson($url, ['product_sku' => 'COF-1', 'reason' => 'issue', 'quantity' => '5', 'operation_key' => 'form-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertSame(0, DB::table('inventory_operations')->count());

        $this->actingAs($manager)->postJson($url, ['product_sku' => 'COF-1', 'reason' => 'receipt', 'quantity' => '5', 'operation_key' => 'form-1'])->assertCreated();
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $productId, 'quantity' => '5.000']);
    }

    public function test_requests_without_a_key_keep_booking_every_time(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId, 'COF-1');
        $this->actAsTenant($tenantId);
        $url = route('inventory.stock.movements.store', ['location' => $location->id]);
        $payload = ['product_sku' => 'COF-1', 'reason' => 'receipt', 'quantity' => '5'];

        $this->actingAs($manager)->postJson($url, $payload)->assertCreated();
        $this->actingAs($manager)->postJson($url, $payload)->assertCreated();

        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $productId, 'quantity' => '10.000']);
    }

    public function test_a_replayed_transfer_moves_the_stock_once(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $from = $this->createLocation($tenantId, ['code' => 'A', 'name' => 'A']);
        $to = $this->createLocation($tenantId, ['code' => 'B', 'name' => 'B']);
        [$productId] = $this->createProduct($tenantId, 'COF-1');
        $this->createStockLevel($tenantId, $from->id, $productId, '10.000');
        $this->actAsTenant($tenantId);
        $payload = [
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'lines' => [['product_sku' => 'COF-1', 'quantity' => '4']],
            'operation_key' => 'transfer-1',
        ];

        $first = $this->actingAs($manager)->postJson(route('inventory.transfers.store'), $payload)->assertCreated();
        $second = $this->actingAs($manager)->postJson(route('inventory.transfers.store'), $payload)->assertOk();

        $this->assertSame($first->json('transfer.id'), $second->json('transfer.id'));
        $this->assertSame(1, DB::table('inventory_stock_transfers')->count());
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $from->id, 'product_id' => $productId, 'quantity' => '6.000']);
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $to->id, 'product_id' => $productId, 'quantity' => '4.000']);

        $payload['lines'][0]['quantity'] = '5';
        $this->actingAs($manager)->postJson(route('inventory.transfers.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('operation_key');
    }

    public function test_the_same_key_may_be_used_by_another_tenant_and_not_across_kinds(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        $this->createProduct($tenantA, 'COF-1');
        $this->createProduct($tenantB, 'COF-1');

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->postJson(route('inventory.stock.movements.store', ['location' => $locationA->id]), ['product_sku' => 'COF-1', 'reason' => 'receipt', 'quantity' => '1', 'operation_key' => 'shared'])->assertCreated();

        $this->actAsTenant($tenantB);
        $this->app->forgetScopedInstances();
        $this->actingAs($managerB)->postJson(route('inventory.stock.movements.store', ['location' => $locationB->id]), ['product_sku' => 'COF-1', 'reason' => 'receipt', 'quantity' => '1', 'operation_key' => 'shared'])->assertCreated();

        $this->assertSame(2, DB::table('inventory_operations')->where('operation_key', 'shared')->count());
    }
}
