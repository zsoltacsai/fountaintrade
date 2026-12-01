<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PurchaseReceiptTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    public function test_a_receipt_increases_the_stock_and_stores_the_totals(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $productId = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'supplier_id' => $supplier->id,
                'lines' => [[
                    'product_sku' => 'COF-500',
                    'quantity' => '2',
                    'unit_cost' => '1000',
                    'vat_rate_bp' => 2700,
                ]],
            ]))
            ->assertRedirect(route('purchasing.index'))
            ->assertSessionHasNoErrors();

        $receipt = Receipt::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame($tenantId, $receipt->tenant_id);
        $this->assertSame('Bean Supplier', $receipt->supplier_name);
        $this->assertSame(2000, $receipt->net_total);
        $this->assertSame(540, $receipt->vat_total);
        $this->assertSame(2540, $receipt->gross_total);
        $this->assertCount(1, $receipt->lines);
        $this->assertSame('Coffee beans', $receipt->lines->first()->description);
        $this->assertSame('2.000', $receipt->lines->first()->quantity);

        $this->assertDatabaseHas('inventory_stock_levels', [
            'tenant_id' => $tenantId,
            'location_id' => $location,
            'product_id' => $productId,
            'quantity' => '2.000',
        ]);
        $this->assertDatabaseHas('inventory_stock_movements', [
            'tenant_id' => $tenantId,
            'location_id' => $location,
            'product_id' => $productId,
            'reason' => 'receipt',
            'quantity' => '2.000',
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'purchasing.receipt.received',
            'tenant_id' => $tenantId,
            'subject_type' => 'purchasing_receipt',
            'subject_id' => $receipt->id,
        ]);
    }

    public function test_a_receipt_with_multiple_lines_sums_each_vat_rate(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $coffeeId = $this->createProduct($tenantId, 'COF-500', 'Coffee beans');
        $teaId = $this->createProduct($tenantId, 'TEA-100', 'Tea leaves');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'lines' => [
                    ['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '1000', 'vat_rate_bp' => 2700],
                    ['product_sku' => 'TEA-100', 'quantity' => '1', 'unit_cost' => '500', 'vat_rate_bp' => 500],
                ],
            ]))
            ->assertRedirect(route('purchasing.index'))
            ->assertSessionHasNoErrors();

        $receipt = Receipt::withoutTenantScope()->firstOrFail();

        $this->assertSame(2500, $receipt->net_total);
        $this->assertSame(565, $receipt->vat_total);
        $this->assertSame(3065, $receipt->gross_total);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $coffeeId, 'quantity' => '2.000']);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $teaId, 'quantity' => '1.000']);
    }

    public function test_the_received_event_is_dispatched(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        Event::fake([PurchaseReceived::class]);

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location]))
            ->assertRedirect(route('purchasing.index'));

        Event::assertDispatched(PurchaseReceived::class, fn (PurchaseReceived $event): bool => $event->tenantId === $tenantId
            && $event->locationId === $location
            && $event->grossTotal === 2540);
    }

    public function test_deleting_a_supplier_keeps_the_receipt_supplier_snapshot(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Snapshot Supplier']);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('purchasing.receipts.store'), $this->receiptPayload([
            'location_id' => $location,
            'supplier_id' => $supplier->id,
        ]));

        $this->actingAs($manager)->delete(route('purchasing.suppliers.destroy', ['supplier' => $supplier->id]));

        $receipt = Receipt::withoutTenantScope()->firstOrFail();

        $this->assertNull($receipt->supplier_id);
        $this->assertSame('Snapshot Supplier', $receipt->supplier_name);
    }

    public function test_an_unknown_product_line_is_rejected_and_nothing_is_written(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'lines' => [['product_sku' => 'MISSING', 'quantity' => '1', 'unit_cost' => '10', 'vat_rate_bp' => 2700]],
            ]))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
        $this->assertDatabaseCount('inventory_stock_movements', 0);
        $this->assertDatabaseCount('inventory_stock_levels', 0);
    }

    public function test_an_inactive_product_line_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        DB::table('catalog_products')->insert([
            'tenant_id' => $tenantId,
            'sku' => 'OLD-1',
            'name' => 'Retired product',
            'type' => 'finished_good',
            'description' => null,
            'active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'lines' => [['product_sku' => 'OLD-1', 'quantity' => '1', 'unit_cost' => '10', 'vat_rate_bp' => 2700]],
            ]))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_an_inactive_location_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location]))
            ->assertSessionHasErrors('location_id');

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_a_supplier_of_another_tenant_is_rejected(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignSupplier = $this->createSupplier($tenantB, ['name' => 'Foreign supplier']);
        $location = $this->createLocation($tenantA);
        $this->createProduct($tenantA);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'supplier_id' => $foreignSupplier->id,
            ]))
            ->assertSessionHasErrors('supplier_id');

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_a_location_of_another_tenant_is_rejected(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignLocation = $this->createLocation($tenantB);
        $this->createProduct($tenantA);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $foreignLocation]))
            ->assertSessionHasErrors('location_id');

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_invalid_receipt_input_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'lines' => [['product_sku' => 'COF-500', 'quantity' => '0', 'unit_cost' => '1000', 'vat_rate_bp' => 2700]],
            ]))
            ->assertSessionHasErrors('lines.0.quantity');

        $this->actingAs($manager)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'lines' => [],
            ]))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_the_receipt_list_is_isolated_between_tenants(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB);
        $this->createProduct($tenantB);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)
            ->post(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $locationB]))
            ->assertSessionHasNoErrors();

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->get(route('purchasing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->has('receipts', 0));

        $this->assertSame(1, Receipt::withoutTenantScope()->count());
    }

    public function test_a_receipt_returns_json(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location]))
            ->assertCreated()
            ->assertJsonPath('receipt.gross_total', 2540)
            ->assertJsonPath('receipt.currency', 'HUF')
            ->assertJsonCount(1, 'receipt.lines');
    }
}
