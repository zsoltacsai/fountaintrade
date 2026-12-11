<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Purchasing\LastPurchasePrices;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PurchaseLastPriceTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_the_latest_receipt_cost_of_the_product_is_suggested(): void
    {
        [$tenantId, $manager, $location] = $this->workspace();
        $this->actAsTenant($tenantId);
        $this->receive($manager, $location, 'COF-500', '1000', null, '2026-11-01 10:00:00');
        $this->receive($manager, $location, 'COF-500', '1200', null, '2026-11-20 10:00:00');
        $this->receive($manager, $location, 'COF-500', '900', null, '2026-11-10 10:00:00');

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))
            ->assertOk()
            ->assertJsonPath('last_price.unit_cost', '1200')
            ->assertJsonPath('last_price.vat_rate_bp', 2700)
            ->assertJsonPath('last_price.same_supplier', false)
            ->assertJsonPath('last_price.currency', 'HUF');
    }

    public function test_the_price_from_the_same_supplier_wins_over_a_newer_one_from_another(): void
    {
        [$tenantId, $manager, $location] = $this->workspace();
        $mine = $this->createSupplier($tenantId, ['name' => 'Mine']);
        $other = $this->createSupplier($tenantId, ['name' => 'Other']);
        $this->actAsTenant($tenantId);
        $this->receive($manager, $location, 'COF-500', '1000', $mine->id, '2026-11-01 10:00:00');
        $this->receive($manager, $location, 'COF-500', '800', $other->id, '2026-11-20 10:00:00');

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500', 'supplier_id' => $mine->id]))
            ->assertOk()
            ->assertJsonPath('last_price.unit_cost', '1000')
            ->assertJsonPath('last_price.supplier_name', 'Mine')
            ->assertJsonPath('last_price.same_supplier', true);

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))
            ->assertOk()
            ->assertJsonPath('last_price.unit_cost', '800')
            ->assertJsonPath('last_price.supplier_name', 'Other');
    }

    public function test_it_falls_back_to_another_supplier_when_the_requested_one_never_delivered_the_product(): void
    {
        [$tenantId, $manager, $location] = $this->workspace();
        $mine = $this->createSupplier($tenantId, ['name' => 'Mine']);
        $other = $this->createSupplier($tenantId, ['name' => 'Other']);
        $this->actAsTenant($tenantId);
        $this->receive($manager, $location, 'COF-500', '800', $other->id, '2026-11-20 10:00:00');

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500', 'supplier_id' => $mine->id]))
            ->assertOk()
            ->assertJsonPath('last_price.unit_cost', '800')
            ->assertJsonPath('last_price.same_supplier', false);
    }

    public function test_there_is_no_suggestion_without_history_or_for_an_unknown_product(): void
    {
        [$tenantId, $manager] = $this->workspace();
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))
            ->assertOk()
            ->assertJsonPath('last_price', null);
        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'NOPE']))
            ->assertOk()
            ->assertJsonPath('last_price', null);
    }

    public function test_the_suggestion_never_comes_from_another_workspace(): void
    {
        [$tenantId, $manager, $location] = $this->workspace();
        [$otherTenant, $otherManager, $otherLocation] = $this->workspace();
        $this->actAsTenant($otherTenant);
        $this->receive($otherManager, $otherLocation, 'COF-500', '5000', null, '2026-11-20 10:00:00');

        $this->actAsTenant($tenantId);
        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))
            ->assertOk()
            ->assertJsonPath('last_price', null);

        $this->receive($manager, $location, 'COF-500', '1000', null, '2026-11-01 10:00:00');
        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))
            ->assertOk()
            ->assertJsonPath('last_price.unit_cost', '1000');
    }

    public function test_a_receipt_in_another_currency_is_not_suggested(): void
    {
        [$tenantId, $manager, $location] = $this->workspace();
        $this->actAsTenant($tenantId);
        $this->receive($manager, $location, 'COF-500', '1000', null, '2026-11-01 10:00:00');
        $this->receive($manager, $location, 'COF-500', '7', null, '2026-11-20 10:00:00');
        DB::table('purchasing_receipts')->where('received_at', '2026-11-20 10:00:00')->update(['currency_code' => 'EUR']);

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))
            ->assertOk()
            ->assertJsonPath('last_price.unit_cost', '1000');
    }

    public function test_receipts_against_orders_and_anonymized_receipts_count_too(): void
    {
        [$tenantId, $manager, $location] = $this->workspace();
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->actAsTenant($tenantId);
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, [
                'lines' => [['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '950', 'vat_rate_bp' => 500]],
            ]))
            ->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) DB::table('purchasing_order_lines')->where('order_id', $orderId)->value('id');
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'last-price-0001',
                'lines' => [['order_line_id' => $lineId, 'quantity' => '2']],
            ])
            ->assertCreated();
        DB::table('purchasing_receipts')->update(['supplier_id' => null, 'supplier_name' => null]);

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))
            ->assertOk()
            ->assertJsonPath('last_price.unit_cost', '950')
            ->assertJsonPath('last_price.vat_rate_bp', 500)
            ->assertJsonPath('last_price.supplier_name', null);
    }

    public function test_the_lookup_runs_a_constant_number_of_queries_for_many_products(): void
    {
        [$tenantId, $manager, $location] = $this->workspace();
        $supplier = $this->createSupplier($tenantId, ['name' => 'Mine']);
        $productIds = [];

        for ($i = 1; $i <= 30; $i++) {
            $productIds[] = $this->createProduct($tenantId, 'SKU-'.$i, 'Product '.$i);
        }

        $this->actAsTenant($tenantId);

        foreach ([1, 2, 3] as $round) {
            foreach (['SKU-1', 'SKU-2', 'SKU-3'] as $sku) {
                $this->receive($manager, $location, $sku, (string) (100 * $round), $supplier->id, '2026-11-0'.$round.' 10:00:00');
            }
        }

        $service = $this->app->make(LastPurchasePrices::class);
        $service->forProducts([$productIds[0]], $supplier->id);
        $few = $this->queryCount($service, [$productIds[0], $productIds[5]], $supplier->id);
        $many = $this->queryCount($service, $productIds, $supplier->id);

        $this->assertSame($few, $many);
        $this->assertLessThanOrEqual(6, $many);
        $prices = $service->forProducts($productIds, $supplier->id);
        $this->assertCount(3, $prices);
        $this->assertSame(300, $prices[$productIds[0]]->unitCostNet);
        $this->assertTrue($prices[$productIds[0]]->fromRequestedSupplier);
    }

    public function test_the_service_needs_a_workspace(): void
    {
        $this->expectException(InvalidPurchase::class);

        $this->app->make(LastPurchasePrices::class)->forProducts([1]);
    }

    public function test_the_lookup_validates_its_input(): void
    {
        [$tenantId, $manager] = $this->workspace();
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('purchasing.orders.last-price'))->assertUnprocessable()->assertJsonValidationErrors(['sku']);
        $this->actingAs($manager)->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500', 'supplier_id' => 'x']))->assertUnprocessable()->assertJsonValidationErrors(['supplier_id']);
    }

    public function test_the_lookup_is_hidden_while_the_feature_flag_is_off(): void
    {
        [$tenantId, $manager] = $this->workspace();
        $this->actAsTenant($tenantId);
        $this->disableFeature('purchasing.orders');

        $this->actingAs($manager)->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']))->assertNotFound();
    }

    /**
     * @return iterable<string, array{SystemRole, bool}>
     */
    public static function roles(): iterable
    {
        yield 'owner' => [SystemRole::Owner, true];
        yield 'manager' => [SystemRole::Manager, true];
        yield 'cashier' => [SystemRole::Cashier, false];
        yield 'accountant' => [SystemRole::Accountant, false];
    }

    #[DataProvider('roles')]
    public function test_the_lookup_follows_the_purchasing_view_permission(SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($user)->getJson(route('purchasing.orders.last-price', ['sku' => 'COF-500']));

        $allowed ? $response->assertOk() : $response->assertForbidden();
    }

    /**
     * @param  list<int>  $ids
     */
    private function queryCount(LastPurchasePrices $service, array $ids, ?int $supplierId): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->forProducts($ids, $supplierId);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * @return array{0: int, 1: User, 2: int}
     */
    private function workspace(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);

        return [$tenantId, $manager, $location];
    }

    private function receive(User $user, int $location, string $sku, string $unitCost, ?int $supplierId, string $receivedAt): void
    {
        $id = (int) $this->actingAs($user)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'supplier_id' => $supplierId,
                'lines' => [['product_sku' => $sku, 'quantity' => '1', 'unit_cost' => $unitCost, 'vat_rate_bp' => 2700]],
            ]))
            ->assertCreated()
            ->json('receipt.id');

        DB::table('purchasing_receipts')->where('id', $id)->update(['received_at' => $receivedAt]);
    }
}
