<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Contracts\SupplierData;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Privacy\ExpiredReceiptAnonymizer;
use FountainTrade\Purchasing\Purchasing\ReceivePurchase;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseDeliveryNoteTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_the_same_number_for_the_same_supplier_is_a_warning_naming_the_conflicting_receipt(): void
    {
        [$tenantId, $manager, $location, $supplierId] = $this->workspace();

        $firstReceipt = $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'DN-100']);
        [$orderId, $lineId] = $this->orderLine($manager, $supplierId, $location);

        $response = $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', 'second-key-0001', ['delivery_note_number' => 'DN-100']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['delivery_note_conflict']);

        $message = (string) $response->json('errors.delivery_note_conflict.0');
        $this->assertStringContainsString('#'.$firstReceipt, $message);
        $this->assertStringContainsString('Bean Supplier', $message);
        $this->assertSame(1, DB::table('purchasing_receipts')->where('tenant_id', $tenantId)->count());
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => '1.000']);
        $this->assertDatabaseHas('purchasing_orders', ['id' => $orderId, 'status' => 'ordered']);
    }

    public function test_a_conscious_override_with_a_reason_records_the_receipt_and_is_logged(): void
    {
        [$tenantId, $manager, $location, $supplierId] = $this->workspace();

        $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'DN-100']);
        [$orderId, $lineId] = $this->orderLine($manager, $supplierId, $location);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', 'second-key-0001', [
                'delivery_note_number' => 'DN-100',
                'delivery_note_override_reason' => '  Supplier reused the number for a second truck  ',
            ]))
            ->assertCreated();

        $this->assertSame(2, DB::table('purchasing_receipts')->where('tenant_id', $tenantId)->where('delivery_note_number', 'DN-100')->count());
        $this->assertDatabaseHas('purchasing_receipts', ['idempotency_key' => 'second-key-0001', 'delivery_note_override_reason' => 'Supplier reused the number for a second truck']);
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => '2.000']);

        $contexts = DB::table('core_audit_logs')->where('action', 'purchasing.receipt.received')->orderBy('id')->pluck('context')->map(static fn ($context): array => json_decode((string) $context, true))->all();
        $this->assertCount(2, $contexts);
        $this->assertArrayNotHasKey('delivery_note_override_reason', $contexts[0]);
        $this->assertSame('Supplier reused the number for a second truck', $contexts[1]['delivery_note_override_reason']);
    }

    public function test_the_same_number_at_another_supplier_is_not_a_conflict(): void
    {
        [$tenantId, $manager, $location, $supplierId] = $this->workspace();
        $other = $this->createSupplier($tenantId, ['name' => 'Tea Supplier']);

        $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'DN-100']);
        [$orderId, $lineId] = $this->orderLine($manager, $other->id, $location);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', 'second-key-0001', ['delivery_note_number' => 'DN-100']))
            ->assertCreated();

        $this->assertNull(DB::table('purchasing_receipts')->where('idempotency_key', 'second-key-0001')->value('delivery_note_override_reason'));
    }

    public function test_the_same_number_in_another_tenant_is_not_a_conflict(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();
        $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'DN-100']);

        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $otherLocation = $this->createLocation($otherTenant);
        $otherSupplier = $this->createSupplier($otherTenant, ['name' => 'Bean Supplier']);
        $this->createProduct($otherTenant);
        $this->actAsTenant($otherTenant);

        $this->actingAs($otherManager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload([
                'supplier_id' => $otherSupplier->id,
                'location_id' => $otherLocation,
                'delivery_note_number' => 'DN-100',
            ]))
            ->assertCreated();
    }

    public function test_the_comparison_ignores_case_and_repeated_spaces(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();

        $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'dn   100']);
        [$orderId, $lineId] = $this->orderLine($manager, $supplierId, $location);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', 'second-key-0001', ['delivery_note_number' => '  DN 100 ']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['delivery_note_conflict']);

        $this->assertSame('dn 100', DB::table('purchasing_receipts')->where('idempotency_key', 'first-key-0001')->value('delivery_note_number'));
    }

    public function test_replaying_an_overridden_receipt_with_its_key_does_not_warn_again(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();

        $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'DN-100']);
        [$orderId, $lineId] = $this->orderLine($manager, $supplierId, $location);
        $payload = $this->receivePayload($lineId, '1', 'second-key-0001', [
            'delivery_note_number' => 'DN-100',
            'delivery_note_override_reason' => 'Second truck',
        ]);

        $this->actingAs($manager)->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $payload)->assertCreated();
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertSame(2, DB::table('purchasing_receipts')->where('delivery_note_number', 'DN-100')->count());
    }

    public function test_a_different_override_reason_under_a_used_key_is_an_idempotency_conflict(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();

        $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'DN-100']);
        [$orderId, $lineId] = $this->orderLine($manager, $supplierId, $location);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', 'second-key-0001', ['delivery_note_number' => 'DN-100', 'delivery_note_override_reason' => 'Second truck']))
            ->assertCreated();
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', 'second-key-0001', ['delivery_note_number' => 'DN-100', 'delivery_note_override_reason' => 'Another story']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);
    }

    public function test_an_unneeded_override_reason_is_not_stored(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();

        $this->receiveOrderLine($manager, $this->orderLine($manager, $supplierId, $location), '1', 'first-key-0001', ['delivery_note_number' => 'DN-100', 'delivery_note_override_reason' => 'Not needed']);

        $this->assertNull(DB::table('purchasing_receipts')->value('delivery_note_override_reason'));
    }

    public function test_a_too_short_override_reason_is_rejected(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();
        [$orderId, $lineId] = $this->orderLine($manager, $supplierId, $location);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', 'first-key-0001', ['delivery_note_number' => 'DN-100', 'delivery_note_override_reason' => 'x']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['delivery_note_override_reason']);
    }

    public function test_direct_receipts_follow_the_same_rule(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();
        $payload = $this->receiptPayload(['supplier_id' => $supplierId, 'location_id' => $location, 'delivery_note_number' => 'DN-200']);

        $first = (int) $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $payload)->assertCreated()->json('receipt.id');

        $response = $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['delivery_note_conflict']);
        $this->assertStringContainsString('#'.$first, (string) $response->json('errors.delivery_note_conflict.0'));
        $this->assertSame(1, DB::table('purchasing_receipts')->count());

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), [...$payload, 'delivery_note_override_reason' => 'Second delivery'])
            ->assertCreated();
        $this->assertSame(2, DB::table('purchasing_receipts')->count());
    }

    public function test_leading_zeros_are_part_of_the_number(): void
    {
        [, $manager, $location, $supplierId] = $this->workspace();

        foreach (['0042', '42'] as $number) {
            $this->actingAs($manager)
                ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['supplier_id' => $supplierId, 'location_id' => $location, 'delivery_note_number' => $number]))
                ->assertCreated();
        }

        $this->assertSame(['0042', '42'], DB::table('purchasing_receipts')->orderBy('id')->pluck('delivery_note_number')->all());
    }

    public function test_a_direct_receipt_replayed_after_a_concurrent_commit_is_a_replay_not_a_conflict(): void
    {
        [$tenantId, , $location, $supplierId] = $this->workspace();
        $service = $this->app->make(ReceivePurchase::class);
        $lines = [['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '1000', 'vat_rate_bp' => 2700]];
        $firstOutcome = null;
        $inner = $this->app->make(SupplierDirectory::class);

        $this->app->instance(SupplierDirectory::class, new class($inner, static function () use (&$firstOutcome, $service, $location, $supplierId, $lines): void {
            $firstOutcome = $service->complete($location, $supplierId, null, null, $lines, 'racing-key-0001', 'DN-RACE');
        }) implements SupplierDirectory
        {

            private bool $raced = false;

            public function __construct(private SupplierDirectory $inner, private \Closure $race) {}

            public function all(): array
            {
                return $this->inner->all();
            }

            public function find(int|string $id): ?SupplierData
            {
                if (! $this->raced) {
                    $this->raced = true;
                    ($this->race)();
                }

                return $this->inner->find($id);
            }
        });

        $second = $this->app->make(ReceivePurchase::class)->complete($location, $supplierId, null, null, $lines, 'racing-key-0001', 'DN-RACE');

        $this->assertNotNull($firstOutcome);
        $this->assertFalse($firstOutcome->replayed);
        $this->assertTrue($second->replayed);
        $this->assertSame($firstOutcome->receipt->id, $second->receipt->id);
        $this->assertSame(1, DB::table('purchasing_receipts')->where('tenant_id', $tenantId)->count());
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => '2.000']);
    }

    public function test_a_receipt_without_a_supplier_is_not_checked(): void
    {
        [, $manager, $location] = $this->workspace();
        $payload = $this->receiptPayload(['supplier_id' => null, 'location_id' => $location, 'delivery_note_number' => 'DN-300']);

        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $payload)->assertCreated();
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $payload)->assertCreated();

        $this->assertSame(2, DB::table('purchasing_receipts')->where('delivery_note_number', 'DN-300')->count());
    }

    public function test_the_retention_anonymizer_clears_the_override_reason(): void
    {
        [$tenantId, $manager, $location, $supplierId] = $this->workspace();
        $payload = $this->receiptPayload(['supplier_id' => $supplierId, 'location_id' => $location, 'delivery_note_number' => 'DN-400']);

        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $payload)->assertCreated();
        $overridden = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), [...$payload, 'delivery_note_override_reason' => 'Call Jane about it'])
            ->assertCreated()
            ->json('receipt.id');
        DB::table('purchasing_receipts')->update(['received_at' => '2020-01-01 00:00:00']);

        $this->app->make(ExpiredReceiptAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::parse('2021-01-01'));

        $row = DB::table('purchasing_receipts')->where('id', $overridden)->first();
        $this->assertNull($row->delivery_note_override_reason);
        $this->assertNull($row->delivery_note_number);
    }

    /**
     * @return array{0: int, 1: User, 2: int, 3: int}
     */
    private function workspace(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        return [$tenantId, $manager, $location, $supplier->id];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function orderLine(User $manager, int $supplierId, int $location): array
    {
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierId, $location))
            ->assertCreated()
            ->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();

        return [$orderId, (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->orderBy('id')->value('id')];
    }

    /**
     * @param  array{0: int, 1: int}  $orderLine
     * @param  array<string, mixed>  $extra
     */
    private function receiveOrderLine(User $manager, array $orderLine, string $quantity, string $key, array $extra = []): int
    {
        [$orderId, $lineId] = $orderLine;

        return (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, $quantity, $key, $extra))
            ->assertCreated()
            ->json('receipt.id');
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function receivePayload(int $lineId, string $quantity, string $key, array $extra = []): array
    {
        return array_replace([
            'idempotency_key' => $key,
            'lines' => [['order_line_id' => $lineId, 'quantity' => $quantity]],
        ], $extra);
    }
}
