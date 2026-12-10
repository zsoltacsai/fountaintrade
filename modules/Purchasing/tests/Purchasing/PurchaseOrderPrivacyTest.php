<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Purchasing\Import\PurchaseReferenceGuard;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Privacy\ExpiredReceiptAnonymizer;
use FountainTrade\Purchasing\Privacy\SupplierPersonalDataEraser;
use FountainTrade\Purchasing\Privacy\SupplierPersonalDataSource;
use FountainTrade\Purchasing\Privacy\SupplierTenantData;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseOrderPrivacyTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_erasing_a_supplier_clears_the_notes_and_names_of_its_orders_only(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $erased = $this->createSupplier($tenantId, ['name' => 'Erased Kft.']);
        $kept = $this->createSupplier($tenantId, ['name' => 'Kept Kft.']);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $erasedOrder = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($erased->id, $location, ['note' => 'call Jane']))
            ->json('order.id');
        $keptOrder = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($kept->id, $location, ['note' => 'keep me']))
            ->json('order.id');

        $subject = new PersonalDataSubject(SupplierPersonalDataSource::SUBJECT_TYPE, $erased->id, $tenantId);
        $exported = $this->app->make(SupplierPersonalDataSource::class)->collect($subject);
        $this->assertContains('call Jane', array_column($exported->records, 'note'));

        $this->app->make(SupplierPersonalDataEraser::class)->erase($subject);

        $cleared = Order::withoutTenantScope()->findOrFail($erasedOrder);
        $this->assertNull($cleared->note);
        $this->assertNull($cleared->supplier_name);
        $this->assertSame($erased->id, $cleared->supplier_id);
        $untouched = Order::withoutTenantScope()->findOrFail($keptOrder);
        $this->assertSame('keep me', $untouched->note);
        $this->assertSame('Kept Kft.', $untouched->supplier_name);
    }

    public function test_the_workspace_export_and_erasure_cover_the_orders(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $otherLocation = $this->createLocation($otherTenant);
        $supplier = $this->createSupplier($tenantId);
        $otherSupplier = $this->createSupplier($otherTenant);
        $this->createProduct($tenantId);
        $this->createProduct($otherTenant);

        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, ['note' => 'mine']))->assertCreated();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherManager)->postJson(route('purchasing.orders.store'), $this->orderPayload($otherSupplier->id, $otherLocation, ['note' => 'theirs']))->assertCreated();

        $data = $this->app->make(SupplierTenantData::class);

        $notes = array_column($data->collectForTenant($tenantId)->records, 'note');
        $this->assertContains('mine', $notes);
        $this->assertNotContains('theirs', $notes);

        $data->eraseTenant($tenantId);

        $this->assertNull(Order::withoutTenantScope()->where('tenant_id', $tenantId)->value('note'));
        $this->assertSame('theirs', Order::withoutTenantScope()->where('tenant_id', $otherTenant)->value('note'));
    }

    public function test_the_retention_anonymizer_clears_old_orders_of_the_tenant_only(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $otherLocation = $this->createLocation($otherTenant);
        $supplier = $this->createSupplier($tenantId);
        $otherSupplier = $this->createSupplier($otherTenant);
        $this->createProduct($tenantId);
        $this->createProduct($otherTenant);

        $this->actAsTenant($tenantId);
        $oldId = (int) $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->json('order.id');
        $newId = (int) $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->json('order.id');
        $this->actAsTenant($otherTenant);
        $foreignId = (int) $this->actingAs($otherManager)->postJson(route('purchasing.orders.store'), $this->orderPayload($otherSupplier->id, $otherLocation))->json('order.id');

        DB::table('purchasing_orders')->whereIn('id', [$oldId, $foreignId])->update(['created_at' => '2020-01-01 00:00:00']);

        $outcome = $this->app->make(ExpiredReceiptAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::parse('2021-01-01'));

        $this->assertSame(2, $outcome->anonymized);
        $old = Order::withoutTenantScope()->findOrFail($oldId);
        $this->assertNull($old->supplier_id);
        $this->assertNull($old->supplier_name);
        $this->assertNull($old->note);
        $this->assertSame(ExpiredReceiptAnonymizer::MARKER, OrderLine::withoutTenantScope()->where('order_id', $oldId)->value('description'));
        $this->assertSame($supplier->id, Order::withoutTenantScope()->findOrFail($newId)->supplier_id);
        $this->assertSame($otherSupplier->id, Order::withoutTenantScope()->findOrFail($foreignId)->supplier_id);
        $this->assertNotSame(ExpiredReceiptAnonymizer::MARKER, OrderLine::withoutTenantScope()->where('order_id', $foreignId)->value('description'));
    }

    public function test_the_retention_anonymizer_clears_the_delivery_note_of_old_receipts_only(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $otherLocation = $this->createLocation($otherTenant);
        $this->createProduct($tenantId);
        $this->createProduct($otherTenant);

        $this->actAsTenant($tenantId);
        $oldId = (int) $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'privacy-key-0001', 'delivery_note_number' => 'DN-OLD']))->json('receipt.id');
        $newId = (int) $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'privacy-key-0002', 'delivery_note_number' => 'DN-NEW']))->json('receipt.id');
        $this->actAsTenant($otherTenant);
        $foreignId = (int) $this->actingAs($otherManager)->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $otherLocation, 'idempotency_key' => 'privacy-key-0003', 'delivery_note_number' => 'DN-FOREIGN']))->json('receipt.id');

        DB::table('purchasing_receipts')->whereIn('id', [$oldId, $foreignId])->update(['received_at' => '2020-01-01 00:00:00']);
        DB::table('purchasing_receipts')->whereIn('id', [$oldId, $newId, $foreignId])->update(['note' => null, 'actor_id' => null]);

        $outcome = $this->app->make(ExpiredReceiptAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::parse('2021-01-01'));

        $this->assertGreaterThanOrEqual(1, $outcome->anonymized);
        $old = DB::table('purchasing_receipts')->where('id', $oldId)->first();
        $this->assertNull($old->delivery_note_number);
        $this->assertSame('privacy-key-0001', $old->idempotency_key);
        $this->assertSame('DN-NEW', DB::table('purchasing_receipts')->where('id', $newId)->value('delivery_note_number'));
        $this->assertSame('DN-FOREIGN', DB::table('purchasing_receipts')->where('id', $foreignId)->value('delivery_note_number'));
    }

    public function test_the_import_revert_guard_treats_orders_as_references(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $unused = $this->createSupplier($tenantId, ['name' => 'Unused']);
        $productId = $this->createProduct($tenantId);
        $unusedProduct = $this->createProduct($tenantId, 'TEA-1', 'Tea');
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->assertCreated();

        $guard = $this->app->make(PurchaseReferenceGuard::class);

        $this->assertTrue($guard->isReferenced('suppliers', $supplier->id));
        $this->assertFalse($guard->isReferenced('suppliers', $unused->id));
        $this->assertTrue($guard->isReferenced('products', $productId));
        $this->assertFalse($guard->isReferenced('products', $unusedProduct));
    }
}
