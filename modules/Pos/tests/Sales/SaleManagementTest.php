<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SaleManagementTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('pos.index'))->assertRedirect(route('login'));
    }

    public function test_a_manager_sees_the_locations_and_the_sales_of_the_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId, ['name' => 'Front shop']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('pos/Index')
                ->has('locations', 1)
                ->where('locations.0.name', 'Front shop')
                ->has('sales', 0)
                ->has('vat_rates', 6)
                ->where('vat_rates.0.value', 'standard')
                ->where('canSell', true)
                ->where('currency', 'HUF'));

        $this->assertGreaterThan(0, $locationId);
    }

    public function test_a_cash_sale_with_a_manual_line_is_recorded_and_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $customerId = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId, [
                'customer_id' => $customerId,
                'cash_received' => '2000',
                'note' => 'Front desk',
            ]))
            ->assertRedirect(route('pos.index'))
            ->assertSessionHasNoErrors();

        $sale = Sale::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame($tenantId, $sale->tenant_id);
        $this->assertSame($locationId, $sale->location_id);
        $this->assertSame($customerId, $sale->customer_id);
        $this->assertSame('HUF', $sale->currency_code);
        $this->assertSame(1000, $sale->net_total);
        $this->assertSame(270, $sale->vat_total);
        $this->assertSame(1270, $sale->gross_total);
        $this->assertSame(2000, $sale->paid_total);
        $this->assertSame(730, $sale->change_total);
        $this->assertSame(1, $sale->lines->count());
        $this->assertSame('Manual line', $sale->lines->first()->description);
        $this->assertSame('standard', $sale->lines->first()->vat_rate_code);
        $this->assertSame('standard', $sale->lines->first()->vat_treatment->value);
        $this->assertNull($sale->lines->first()->product_id);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'pos.sale.completed',
            'tenant_id' => $tenantId,
            'subject_type' => 'pos_sale',
            'subject_id' => $sale->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_card_sale_with_a_product_line_issues_stock(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, ['sku' => 'COF-500', 'name' => 'Coffee']);
        $this->setStock($tenantId, $locationId, $productId, '5');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => 'COF-500',
                    'description' => '',
                    'quantity' => '2',
                    'unit_price' => '500',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertRedirect(route('pos.index'))
            ->assertSessionHasNoErrors();

        $sale = Sale::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame('card', $sale->payment_method->value);
        $this->assertSame($productId, $sale->lines->first()->product_id);
        $this->assertSame('Coffee', $sale->lines->first()->description);
        $this->assertSame('2.000', (string) $sale->lines->first()->quantity);
        $this->assertSame(1270, $sale->gross_total);
        $this->assertSame(1270, $sale->paid_total);
        $this->assertSame(0, $sale->change_total);

        $this->assertSame('3.000', (string) DB::table('inventory_stock_levels')
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->value('quantity'));
        $this->assertSame(1, DB::table('inventory_stock_movements')
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->where('reason', 'issue')
            ->count());
    }

    public function test_a_sale_with_insufficient_stock_is_rejected_without_changes(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, ['sku' => 'LOW-1']);
        $this->setStock($tenantId, $locationId, $productId, '1');
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId, [
                'lines' => [[
                    'product_sku' => 'LOW-1',
                    'description' => '',
                    'quantity' => '2',
                    'unit_price' => '500',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, Sale::withoutTenantScope()->count());
        $this->assertSame('1.000', (string) DB::table('inventory_stock_levels')->where('product_id', $productId)->value('quantity'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidSales(): iterable
    {
        yield 'cash short' => [['cash_received' => '100'], 'cash_received'];
        yield 'unknown customer' => [['customer_id' => 999999], 'customer_id'];
        yield 'unknown product' => [['lines' => [[
            'product_sku' => 'MISSING',
            'description' => '',
            'quantity' => '1',
            'unit_price' => '100',
            'vat_rate_code' => 'standard',
        ]]], 'lines'];
        yield 'empty lines' => [['lines' => []], 'lines'];
        yield 'invalid quantity' => [['lines' => [[
            'product_sku' => null,
            'description' => 'Line',
            'quantity' => 'abc',
            'unit_price' => '100',
            'vat_rate_code' => 'standard',
        ]]], 'lines.0.quantity'];
        yield 'invalid vat rate' => [['lines' => [[
            'product_sku' => null,
            'description' => 'Line',
            'quantity' => '1',
            'unit_price' => '100',
            'vat_rate_code' => 'missing',
        ]]], 'lines'];
        yield 'invalid payment method' => [['payment_method' => 'transfer'], 'payment_method'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidSales')]
    public function test_invalid_sale_input_is_rejected(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('pos.store'), array_replace($this->salePayload($locationId), $overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Sale::withoutTenantScope()->count());
    }

    public function test_an_inactive_location_cannot_sell(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId, ['active' => false]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId))
            ->assertSessionHasErrors('location_id');

        $this->assertSame(0, Sale::withoutTenantScope()->count());
    }

    public function test_the_sale_list_is_scoped_to_the_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)
            ->post(route('pos.store'), $this->salePayload($locationB))
            ->assertRedirect(route('pos.index'));

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)
            ->getJson(route('pos.index'))
            ->assertOk()
            ->assertJsonCount(1, 'locations')
            ->assertJsonCount(0, 'sales');

        $this->assertSame(1, Sale::withoutTenantScope()->count());
        $this->assertGreaterThan(0, $locationA);
    }

    public function test_a_foreign_customer_or_location_cannot_be_used(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreignLocation = $this->createLocation($tenantB);
        $foreignCustomer = $this->createCustomer($tenantB);
        $locationA = $this->createLocation($tenantA);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->post(route('pos.store'), $this->salePayload($foreignLocation))
            ->assertSessionHasErrors('location_id');

        $this->actingAs($managerA)
            ->post(route('pos.store'), $this->salePayload($locationA, ['customer_id' => $foreignCustomer]))
            ->assertSessionHasErrors('customer_id');

        $this->assertSame(0, Sale::withoutTenantScope()->count());
    }

    public function test_a_cashier_can_sell(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)
            ->post(route('pos.store'), $this->salePayload($locationId))
            ->assertRedirect(route('pos.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Sale::withoutTenantScope()->count());
    }

    public function test_the_sale_endpoint_returns_json(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertCreated()
            ->assertJsonPath('sale.gross_total', 1270)
            ->assertJsonPath('sale.change_total', 730)
            ->assertJsonCount(1, 'sale.lines');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function disallowedVatRates(): iterable
    {
        yield 'unknown rate code' => ['missing'];
    }

    #[DataProvider('disallowedVatRates')]
    public function test_unknown_vat_rate_code_returns_422(string $vatRateCode): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Manual line',
                    'quantity' => '1',
                    'unit_price' => '1000',
                    'vat_rate_code' => $vatRateCode,
                ]],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lines');

        $this->assertSame(0, Sale::withoutTenantScope()->count());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function allowedVatRates(): iterable
    {
        yield 'standard' => ['standard', 2700];
        yield 'reduced 18%' => ['reduced_1', 1800];
        yield 'reduced 5%' => ['reduced_2', 500];
        yield 'zero-rated' => ['zero', 0];
        yield 'subject-exempt' => ['aam', 0];
        yield 'activity-exempt' => ['tam', 0];
    }

    #[DataProvider('allowedVatRates')]
    public function test_core_vat_rate_codes_are_accepted(string $vatRateCode, int $vatRateBp): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Manual line',
                    'quantity' => '1',
                    'unit_price' => '1000',
                    'vat_rate_code' => $vatRateCode,
                ]],
            ]))
            ->assertCreated();

        $line = DB::table('pos_sale_lines')->first();
        $this->assertSame($vatRateCode, $line->vat_rate_code);
        $this->assertSame($vatRateBp, (int) $line->vat_rate_basis_points);
        $expectedTreatment = match ($vatRateCode) {
            'zero' => 'zero_rated',
            'aam' => 'subject_exempt',
            'tam' => 'activity_exempt',
            'standard' => 'standard',
            default => 'reduced',
        };
        $this->assertSame($expectedTreatment, $line->vat_treatment);
    }
}
