<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Purchasing\PurchaseLinePreparer;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PurchaseAmountLimitsTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_a_decimal_comma_unit_cost_is_accepted_on_orders_and_receipts(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $line = [['product_sku' => 'COF-500', 'quantity' => '2,5', 'unit_cost' => '1000,50', 'vat_rate_bp' => 2700]];

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, ['lines' => $line]))
            ->assertCreated()
            ->assertJsonPath('order.lines.0.quantity', '2.500');

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'lines' => $line]))
            ->assertCreated();

        $this->assertSame(1001, (int) DB::table('purchasing_order_lines')->value('unit_cost_net'));
        $this->assertSame(1001, (int) DB::table('purchasing_receipt_lines')->value('unit_cost_net'));
    }

    /**
     * @return iterable<string, array{array<string, string|int>}>
     */
    public static function oversizedLines(): iterable
    {
        yield 'net overflows' => [['product_sku' => 'COF-500', 'quantity' => '999999999', 'unit_cost' => '999999999', 'vat_rate_bp' => 2700]];
        yield 'only the gross overflows' => [['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '900000000', 'vat_rate_bp' => 2700]];
        yield 'the sum of the lines overflows' => [['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '999999999', 'vat_rate_bp' => 0]];
    }

    /**
     * @param  array<string, string|int>  $line
     */
    #[DataProvider('oversizedLines')]
    public function test_an_oversized_amount_is_rejected_with_a_validation_error_everywhere(array $line): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $lines = [$line, $line];

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, ['lines' => $lines]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'lines' => $lines]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->assertSame(0, Order::withoutTenantScope()->count());
        $this->assertSame(0, Receipt::withoutTenantScope()->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
    }

    public function test_an_oversized_update_leaves_the_draft_unchanged(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->json('order.id');

        $this->actingAs($manager)
            ->putJson(route('purchasing.orders.update', ['order' => $orderId]), $this->orderPayload($supplier->id, $location, [
                'lines' => [['product_sku' => 'COF-500', 'quantity' => '999999999', 'unit_cost' => '999999999', 'vat_rate_bp' => 2700]],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->assertSame(5080, Order::withoutTenantScope()->findOrFail($orderId)->gross_total);
    }

    public function test_the_currency_has_no_silent_fallback_without_a_tenant_context(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();

        try {
            $this->app->make(PurchaseLinePreparer::class)->currencyCode();
            $this->fail('The missing tenant must not resolve to a currency.');
        } catch (InvalidPurchase $exception) {
            $this->assertSame('unknown_tenant', $exception->reason);
        }
    }
}
