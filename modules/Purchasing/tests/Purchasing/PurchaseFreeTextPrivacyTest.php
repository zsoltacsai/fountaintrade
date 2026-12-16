<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptReversal;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Privacy\ExpiredReceiptAnonymizer;
use FountainTrade\Purchasing\Privacy\SupplierPersonalDataEraser;
use FountainTrade\Purchasing\Privacy\SupplierPersonalDataSource;
use FountainTrade\Purchasing\Privacy\SupplierTenantData;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseFreeTextPrivacyTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_the_supplier_export_and_erasure_cover_the_close_override_and_reversal_reasons(): void
    {
        [$tenantId, $manager, $location, $supplier] = $this->tenantWithReasons();
        $subject = new PersonalDataSubject(SupplierPersonalDataSource::SUBJECT_TYPE, $supplier->id, $tenantId);

        $exported = $this->app->make(SupplierPersonalDataSource::class)->collect($subject);
        $reasons = array_column($exported->records, 'reason');

        $this->assertContains('John Smith went bankrupt', $reasons);
        $this->assertContains('Jane Doe confirmed by phone', $reasons);
        $this->assertContains('Mr Brown refused the pallet', $reasons);

        $this->app->make(SupplierPersonalDataEraser::class)->erase($subject);

        $this->assertNull(Order::withoutTenantScope()->where('tenant_id', $tenantId)->value('close_reason'));
        $this->assertNull(Receipt::withoutTenantScope()->where('tenant_id', $tenantId)->whereNotNull('delivery_note_number')->orderByDesc('id')->value('delivery_note_override_reason'));
        $this->assertNull(ReceiptReversal::withoutTenantScope()->where('tenant_id', $tenantId)->value('reason'));
        $this->assertSame(0, Receipt::withoutTenantScope()->whereNotNull('delivery_note_override_reason')->count());
    }

    public function test_the_workspace_export_and_erasure_cover_the_close_override_and_reversal_reasons_of_that_tenant_only(): void
    {
        [$tenantId] = $this->tenantWithReasons();
        [$otherTenant] = $this->tenantWithReasons();
        $data = $this->app->make(SupplierTenantData::class);

        $reasons = array_column($data->collectForTenant($tenantId)->records, 'reason');
        $this->assertContains('John Smith went bankrupt', $reasons);
        $this->assertContains('Jane Doe confirmed by phone', $reasons);
        $this->assertContains('Mr Brown refused the pallet', $reasons);
        $this->assertCount(3, array_filter($reasons));

        $data->eraseTenant($tenantId);

        $this->assertNull(Order::withoutTenantScope()->where('tenant_id', $tenantId)->value('close_reason'));
        $this->assertSame(0, Receipt::withoutTenantScope()->where('tenant_id', $tenantId)->whereNotNull('delivery_note_override_reason')->count());
        $this->assertNull(ReceiptReversal::withoutTenantScope()->where('tenant_id', $tenantId)->value('reason'));
        $this->assertSame('John Smith went bankrupt', Order::withoutTenantScope()->where('tenant_id', $otherTenant)->value('close_reason'));
        $this->assertSame(1, Receipt::withoutTenantScope()->where('tenant_id', $otherTenant)->whereNotNull('delivery_note_override_reason')->count());
        $this->assertSame('Mr Brown refused the pallet', ReceiptReversal::withoutTenantScope()->where('tenant_id', $otherTenant)->value('reason'));
    }

    public function test_the_retention_anonymizer_clears_the_reversal_reason_and_actor_of_old_reversals(): void
    {
        [$tenantId] = $this->tenantWithReasons();
        DB::table('purchasing_receipt_reversals')->update(['reversed_at' => '2020-01-01 00:00:00']);

        $this->app->make(ExpiredReceiptAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::parse('2021-01-01'));

        $reversal = DB::table('purchasing_receipt_reversals')->where('tenant_id', $tenantId)->first();
        $this->assertNull($reversal->reason);
        $this->assertNull($reversal->actor_id);
    }

    /**
     * @return array{0: int, 1: User, 2: int, 3: Supplier}
     */
    private function tenantWithReasons(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $orderId = (int) $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->value('id');
        $first = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'privacy-key-'.$tenantId.'-1',
                'delivery_note_number' => 'DN-'.$tenantId,
                'lines' => [['order_line_id' => $lineId, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->json('receipt.id');
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'privacy-key-'.$tenantId.'-3',
                'lines' => [['order_line_id' => $lineId, 'quantity' => '1']],
            ])
            ->assertCreated();
        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'supplier_id' => $supplier->id,
                'idempotency_key' => 'privacy-key-'.$tenantId.'-2',
                'delivery_note_number' => 'DN-'.$tenantId,
                'delivery_note_override_reason' => 'Jane Doe confirmed by phone',
            ]))
            ->assertCreated();
        $this->actingAs($manager)->postJson(route('purchasing.receipts.reverse', ['receipt' => $first]), ['reason' => 'Mr Brown refused the pallet'])->assertOk();
        $this->actingAs($manager)->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'John Smith went bankrupt'])->assertOk();

        return [$tenantId, $manager, $location, $supplier];
    }
}
