<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Transfers;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\InvalidStockTransfer;
use FountainTrade\Inventory\Contracts\StockTransferInput;
use FountainTrade\Inventory\Contracts\StockTransferLineInput;
use FountainTrade\Inventory\Contracts\StockTransfers;
use FountainTrade\Inventory\Events\StockChanged;
use FountainTrade\Inventory\Events\StockTransferred;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StockTransferTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_transfer_moves_stock_atomically_and_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $from = $this->createLocation($tenantId, ['name' => 'Warehouse']);
        $to = $this->createLocation($tenantId, ['name' => 'Shop']);
        [$coffee] = $this->createProduct($tenantId, 'COF-1', 'Coffee');
        [$tea] = $this->createProduct($tenantId, 'TEA-1', 'Tea');
        $this->createStockLevel($tenantId, $from->id, $coffee, '10.000');
        $this->createStockLevel($tenantId, $from->id, $tea, '4.000');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('inventory.transfers.store'), [
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'note' => 'Restock',
            'lines' => [
                ['product_sku' => 'COF-1', 'quantity' => '3,5'],
                ['product_sku' => 'TEA-1', 'quantity' => '4'],
            ],
        ])->assertCreated()->assertJsonCount(2, 'transfer.lines');

        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $from->id, 'product_id' => $coffee, 'quantity' => '6.500']);
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $from->id, 'product_id' => $tea, 'quantity' => '0.000']);
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $to->id, 'product_id' => $coffee, 'quantity' => '3.500']);
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $to->id, 'product_id' => $tea, 'quantity' => '4.000']);
        $this->assertDatabaseHas('inventory_stock_movements', ['location_id' => $from->id, 'product_id' => $coffee, 'quantity' => '-3.500', 'reason' => 'transfer_out']);
        $this->assertDatabaseHas('inventory_stock_movements', ['location_id' => $to->id, 'product_id' => $coffee, 'quantity' => '3.500', 'reason' => 'transfer_in']);
        $this->assertDatabaseHas('inventory_stock_transfers', ['tenant_id' => $tenantId, 'from_location_id' => $from->id, 'to_location_id' => $to->id, 'note' => 'Restock', 'actor_id' => $manager->id]);
        $this->assertDatabaseCount('inventory_stock_transfer_lines', 2);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'inventory.stock.transferred', 'tenant_id' => $tenantId, 'actor_id' => $manager->id]);
        $this->assertSame(4, DB::table('core_audit_logs')->where('action', 'inventory.stock.changed')->count());
    }

    public function test_insufficient_stock_rolls_the_whole_transfer_back(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $from = $this->createLocation($tenantId);
        $to = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        [$tea] = $this->createProduct($tenantId, 'TEA-1');
        $this->createStockLevel($tenantId, $from->id, $coffee, '10.000');
        $this->createStockLevel($tenantId, $from->id, $tea, '1.000');
        $this->actAsTenant($tenantId);
        Event::fake([StockTransferred::class, StockChanged::class]);

        $this->actingAs($manager)->postJson(route('inventory.transfers.store'), [
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'lines' => [['product_sku' => 'COF-1', 'quantity' => '5'], ['product_sku' => 'TEA-1', 'quantity' => '2']],
        ])->assertUnprocessable()->assertJsonValidationErrors('lines');

        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $from->id, 'product_id' => $coffee, 'quantity' => '10.000']);
        $this->assertDatabaseMissing('inventory_stock_levels', ['location_id' => $to->id]);
        $this->assertDatabaseCount('inventory_stock_transfers', 0);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
        Event::assertNotDispatched(StockTransferred::class);
        Event::assertNotDispatched(StockChanged::class);
    }

    public function test_invalid_transfers_are_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $from = $this->createLocation($tenantId);
        $to = $this->createLocation($tenantId);
        $inactive = $this->createLocation($tenantId, ['active' => false]);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        $this->createStockLevel($tenantId, $from->id, $coffee, '10.000');
        $this->actAsTenant($tenantId);
        $url = route('inventory.transfers.store');
        $line = ['product_sku' => 'COF-1', 'quantity' => '1'];

        $this->actingAs($manager)->postJson($url, ['from_location_id' => $from->id, 'to_location_id' => $from->id, 'lines' => [$line]])->assertUnprocessable()->assertJsonValidationErrors('to_location_id');
        $this->actingAs($manager)->postJson($url, ['from_location_id' => $from->id, 'to_location_id' => $to->id, 'lines' => []])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->actingAs($manager)->postJson($url, ['from_location_id' => $from->id, 'to_location_id' => $to->id, 'lines' => [['product_sku' => 'COF-1', 'quantity' => '0']]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->actingAs($manager)->postJson($url, ['from_location_id' => $from->id, 'to_location_id' => $to->id, 'lines' => [$line, $line]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->actingAs($manager)->postJson($url, ['from_location_id' => $from->id, 'to_location_id' => $to->id, 'lines' => [['product_sku' => 'NOPE', 'quantity' => '1']]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.product_sku');
        $this->actingAs($manager)->postJson($url, ['from_location_id' => $from->id, 'to_location_id' => $inactive->id, 'lines' => [$line]])->assertUnprocessable()->assertJsonValidationErrors('to_location_id');
        $this->assertDatabaseCount('inventory_stock_transfers', 0);
        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $from->id, 'product_id' => $coffee, 'quantity' => '10.000']);

        $this->expectException(InvalidStockTransfer::class);
        $this->app->make(StockTransfers::class)->transfer(new StockTransferInput($from->id, $from->id, [new StockTransferLineInput($coffee, '1')]));
    }

    public function test_a_foreign_tenant_location_cannot_be_used(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $own = $this->createLocation($tenantA);
        $foreign = $this->createLocation($tenantB);
        [$coffee] = $this->createProduct($tenantA, 'COF-1');
        $this->createStockLevel($tenantA, $own->id, $coffee, '5.000');
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)->postJson(route('inventory.transfers.store'), [
            'from_location_id' => $own->id,
            'to_location_id' => $foreign->id,
            'lines' => [['product_sku' => 'COF-1', 'quantity' => '1']],
        ])->assertNotFound();

        $this->assertDatabaseHas('inventory_stock_levels', ['location_id' => $own->id, 'quantity' => '5.000']);
        $this->assertDatabaseCount('inventory_stock_transfers', 0);
    }

    public function test_the_list_shows_transfers_of_the_tenant_only_and_a_cashier_is_forbidden(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $fromA = $this->createLocation($tenantA);
        $toA = $this->createLocation($tenantA);
        $fromB = $this->createLocation($tenantB);
        $toB = $this->createLocation($tenantB);
        [$productA] = $this->createProduct($tenantA, 'COF-1', 'Coffee');
        [$productB] = $this->createProduct($tenantB, 'COF-1', 'Other coffee');
        $this->createStockLevel($tenantA, $fromA->id, $productA, '5.000');
        $this->createStockLevel($tenantB, $fromB->id, $productB, '5.000');

        $this->actAsTenant($tenantA);
        $transfers = $this->app->make(StockTransfers::class);
        $transfers->transfer(new StockTransferInput($fromA->id, $toA->id, [new StockTransferLineInput($productA, '2')], 'A'));
        $this->app->forgetScopedInstances();
        $this->actAsTenant($tenantB);
        $this->app->make(StockTransfers::class)->transfer(new StockTransferInput($fromB->id, $toB->id, [new StockTransferLineInput($productB, '1')], 'B'));

        $this->actAsTenant($tenantA);
        $this->app->forgetScopedInstances();
        $this->actingAs($manager)->get(route('inventory.transfers.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('inventory/Transfers')
                ->has('transfers', 1)
                ->where('transfers.0.note', 'A')
                ->where('transfers.0.lines.0.name', 'Coffee')
                ->where('transfers.0.lines.0.quantity', '2.000')
                ->where('canManage', true));
        $this->assertNull($this->app->make(StockTransfers::class)->find(1 + (int) DB::table('inventory_stock_transfers')->max('id')));

        $cashier = User::factory()->create();
        $this->joinInventoryTenant($tenantA, $cashier, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('inventory.transfers.index'))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('inventory.transfers.store'), ['from_location_id' => $fromA->id, 'to_location_id' => $toA->id, 'lines' => [['product_sku' => 'COF-1', 'quantity' => '1']]])->assertForbidden();
    }

    public function test_the_manual_movement_form_does_not_accept_transfer_reasons(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId, 'COF-1');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('inventory.stock.movements.store', ['location' => $location->id]), [
            'product_sku' => 'COF-1', 'reason' => 'transfer_in', 'quantity' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->actingAs($manager)->get(route('inventory.stock.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->has('reasons', 3));
    }

    public function test_a_note_at_the_limit_is_kept_on_the_transfer_and_truncated_on_the_movements(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $from = $this->createLocation($tenantId);
        $to = $this->createLocation($tenantId);
        [$coffee] = $this->createProduct($tenantId, 'COF-1');
        $this->createStockLevel($tenantId, $from->id, $coffee, '5.000');
        $this->actAsTenant($tenantId);
        $note = str_repeat('é', 500);

        $this->actingAs($manager)->postJson(route('inventory.transfers.store'), [
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'note' => $note,
            'lines' => [['product_sku' => 'COF-1', 'quantity' => '1']],
        ])->assertCreated();

        $this->assertDatabaseHas('inventory_stock_transfers', ['tenant_id' => $tenantId, 'note' => $note]);
        $this->assertSame(2, DB::table('inventory_stock_movements')->whereIn('reason', ['transfer_out', 'transfer_in'])->where('note', 'like', 'Transfer #%')->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->whereRaw('CHAR_LENGTH(note) > 500')->count());
    }
}
