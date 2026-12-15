<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use App\Models\User;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OfflineReturnSyncTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private int $tenantId;

    private int $locationId;

    private int $productId;

    private User $manager;

    private Device $device;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 12:00:00');
        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->productId = $this->createProduct($this->tenantId, ['sku' => 'RET-1']);
        $this->setStock($this->tenantId, $this->locationId, $this->productId, '10');
        $this->enableFeature('pos.offline');
        [$this->device, $this->token] = $this->pairedDevice($this->tenantId, $this->locationId);
    }

    public function test_a_partial_return_by_line_number_restores_stock_and_is_idempotent(): void
    {
        $sale = $this->offlineSale(1, ['lines' => [
            ['product_sku' => 'RET-1', 'quantity' => '3', 'unit_price' => '1000', 'vat_rate_code' => 'standard'],
            ['product_sku' => null, 'description' => 'Bag', 'quantity' => '1', 'unit_price' => '100', 'vat_rate_code' => 'standard'],
        ]]);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();
        $this->assertSame('7.000', DB::table('inventory_stock_levels')->value('quantity'));

        $return = $this->offlineReturn(2, $sale['client_uuid'], [
            'type' => 'partial',
            'lines' => [['line_no' => 1, 'quantity' => '2']],
        ]);

        $first = $this->apiPost('pos.api.returns.store', $this->token, $return)
            ->assertCreated()
            ->assertJsonPath('return.receipt_number', 'FT-D01-000002')
            ->assertJsonPath('return.gross_total', 2540)
            ->assertJsonPath('return.flags', []);

        $second = $this->apiPost('pos.api.returns.store', $this->token, $return)->assertOk()->assertJsonPath('status', 'replayed');

        $this->assertSame($first->json('return.id'), $second->json('return.id'));
        $this->assertSame(1, DB::table('pos_returns')->count());
        $this->assertSame('9.000', DB::table('inventory_stock_levels')->value('quantity'));
        $this->assertSame($this->device->id, (int) DB::table('pos_returns')->value('device_id'));
    }

    public function test_a_storno_returns_everything_and_a_second_storno_is_a_conflict(): void
    {
        $sale = $this->offlineSale(1);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid']))
            ->assertCreated()
            ->assertJsonPath('return.gross_total', 1270);

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(3, $sale['client_uuid']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'invalid_return');

        $this->assertSame(1, DB::table('pos_returns')->count());
    }

    public function test_a_return_that_stock_rejects_is_a_conflict_instead_of_a_server_error(): void
    {
        $sale = $this->offlineSale(1, ['lines' => [
            ['product_sku' => 'RET-1', 'quantity' => '2', 'unit_price' => '1000', 'vat_rate_code' => 'standard'],
        ]]);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        DB::table('catalog_products')->where('id', $this->productId)->update(['deleted_at' => now()]);

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'invalid_return');
        $this->assertSame('stock_rejected', DB::table('pos_offline_conflicts')->value('detail'));

        $this->assertSame(0, DB::table('pos_returns')->count());
        $this->assertSame(2, (int) DB::table('pos_devices')->where('id', $this->device->id)->value('last_device_sequence'));
    }

    public function test_a_return_for_more_than_was_sold_is_a_conflict(): void
    {
        $sale = $this->offlineSale(1);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid'], [
            'type' => 'partial',
            'lines' => [['line_no' => 1, 'quantity' => '5']],
        ]))->assertAccepted()->assertJsonPath('conflict.reason', 'invalid_return');

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(3, $sale['client_uuid'], [
            'type' => 'partial',
            'lines' => [['line_no' => 9, 'quantity' => '1']],
        ]))->assertAccepted()->assertJsonPath('conflict.reason', 'invalid_return');
    }

    public function test_a_return_for_an_unknown_or_foreign_sale_is_a_conflict_and_can_be_accepted_once_the_sale_arrives(): void
    {
        $sale = $this->offlineSale(1);
        $return = $this->offlineReturn(2, $sale['client_uuid']);

        $conflictId = (int) $this->apiPost('pos.api.returns.store', $this->token, $return)
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'unknown_sale')
            ->json('conflict.id');

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'still_in_conflict');

        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertOk()
            ->assertJsonPath('conflict.status', 'accepted');

        $this->assertSame(1, DB::table('pos_returns')->count());
    }

    public function test_a_device_cannot_return_a_sale_of_another_device(): void
    {
        [, $otherToken] = $this->pairedDevice($this->tenantId, $this->locationId, 'Second till');

        $sale = $this->offlineSale(1);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->apiPost('pos.api.returns.store', $otherToken, $this->offlineReturn(1, $sale['client_uuid'], [], 2))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'unknown_sale');

        $this->assertSame(0, DB::table('pos_returns')->count());
    }

    public function test_a_cash_refund_without_an_open_register_keeps_the_return_with_a_flag(): void
    {
        $sale = $this->offlineSale(1, ['payment_method' => 'cash', 'cash_received' => '2000']);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid'], ['refund_method' => 'cash']))
            ->assertCreated()
            ->assertJsonPath('return.flags', ['cash_not_recorded']);

        $this->assertSame(1, DB::table('pos_returns')->count());
    }

    public function test_a_cash_refund_with_an_open_register_is_recorded_without_a_flag(): void
    {
        $this->actAsTenant($this->tenantId);
        $cash = $this->app->make(CashBook::class);
        $this->actingAs($this->manager);
        $register = $cash->createRegister($this->locationId, 'Main', 'HUF', null);
        $cash->open($register->id, '10000', null);

        $sale = $this->offlineSale(1, ['payment_method' => 'cash', 'cash_received' => '2000']);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid'], ['refund_method' => 'cash']))
            ->assertCreated()
            ->assertJsonPath('return.flags', []);

        $this->assertSame(1, DB::table('cash_movements')->where('reference', 'like', 'return:%')->count());
    }

    public function test_a_return_dated_long_before_the_last_contact_is_a_clock_conflict(): void
    {
        $sale = $this->offlineSale(1);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid'], ['device_completed_at' => '1970-01-01T00:00:00Z']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'clock_in_past');

        $this->assertSame(0, DB::table('pos_returns')->count());
    }

    public function test_a_return_request_is_validated(): void
    {
        $sale = $this->offlineSale(1);
        $this->apiPost('pos.api.sales.store', $this->token, $sale)->assertCreated();

        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, 'bad'))->assertStatus(422);
        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid'], ['type' => 'partial']))->assertStatus(422);
        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid'], ['type' => 'weird']))->assertStatus(422);
        $this->apiPost('pos.api.returns.store', $this->token, $this->offlineReturn(2, $sale['client_uuid'], ['receipt_number' => 'FT-D07-000002']))->assertStatus(422);
        $this->assertSame(0, DB::table('pos_offline_conflicts')->count());
    }
}
