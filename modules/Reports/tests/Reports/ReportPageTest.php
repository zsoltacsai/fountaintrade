<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Reports;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ReportPageTest extends TestCase
{
    use InteractsWithReportTenants;
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));
    }

    public function test_the_default_period_is_the_current_month(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('reports/Index')
                ->where('period.from', CarbonImmutable::now('Europe/Budapest')->startOfMonth()->toDateString())
                ->where('period.to', CarbonImmutable::now('Europe/Budapest')->toDateString())
                ->where('sales.count', 0)
                ->where('purchases.count', 0)
                ->where('invoices.count', 0)
                ->where('canExport', true));
    }

    public function test_the_reports_aggregate_the_period_sales_purchases_invoices_and_stock(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, 'COF-500', 'Coffee 500g');
        $this->createStockLevel($tenantId, $locationId, $productId, '5.000');
        $this->createSale($tenantId, $locationId, '2026-12-05 10:00:00', [
            ['description' => 'Coffee 500g', 'quantity' => '2.000', 'unit_price_net' => 500, 'vat_rate_bp' => 2700, 'net_total' => 1000, 'vat_total' => 270, 'gross_total' => 1270],
            ['description' => 'Tea', 'quantity' => '1.000', 'unit_price_net' => 200, 'vat_rate_bp' => 2700, 'net_total' => 200, 'vat_total' => 54, 'gross_total' => 254],
        ]);
        $this->createSale($tenantId, $locationId, '2026-12-06 12:00:00', [
            ['description' => 'Coffee 500g', 'quantity' => '1.000', 'unit_price_net' => 500, 'vat_rate_bp' => 2700, 'net_total' => 500, 'vat_total' => 135, 'gross_total' => 635],
        ]);
        $this->createSale($tenantId, $locationId, '2026-11-20 09:00:00', [
            ['description' => 'Coffee 500g', 'quantity' => '1.000', 'unit_price_net' => 9999, 'vat_rate_bp' => 0, 'net_total' => 9999, 'vat_total' => 0, 'gross_total' => 9999],
        ]);
        $this->createPurchase($tenantId, $locationId, 'Bean Supplier', '2026-12-10 08:00:00', 2000, 540, 2540);
        $this->createPurchase($tenantId, $locationId, 'Old Supplier', '2026-11-01 08:00:00', 100, 27, 127);
        $this->createInvoice($tenantId, '2026-12-12 09:00:00', 'Kiss Anna', 1000, 270, 1270);
        $this->createInvoice($tenantId, '2026-11-12 09:00:00', 'Old Buyer', 200, 54, 254);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('reports.index', $this->reportQuery()))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('reports/Index')
                ->where('period.from', '2026-12-01')
                ->where('period.to', '2026-12-31')
                ->where('sales.count', 2)
                ->where('sales.net_total', 1700)
                ->where('sales.vat_total', 459)
                ->where('sales.gross_total', 2159)
                ->has('sales.daily', 2)
                ->where('sales.daily.0.date', '2026-12-05')
                ->where('sales.daily.0.gross_total', 1524)
                ->where('sales.daily.1.date', '2026-12-06')
                ->has('sales.top_products', 2)
                ->where('sales.top_products.0.description', 'Coffee 500g')
                ->where('sales.top_products.0.quantity', '3.000')
                ->where('sales.top_products.0.gross_total', 1905)
                ->where('sales.top_products.1.description', 'Tea')
                ->where('purchases.count', 1)
                ->where('purchases.gross_total', 2540)
                ->where('purchases.rows.0.supplier_name', 'Bean Supplier')
                ->where('invoices.count', 1)
                ->where('invoices.gross_total', 1270)
                ->has('stock', 1)
                ->where('stock.0.location_name', 'Main shop')
                ->where('stock.0.sku', 'COF-500')
                ->where('stock.0.product_name', 'Coffee 500g')
                ->where('stock.0.quantity', '5.000'));
    }

    public function test_the_reports_are_scoped_to_the_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB, 'B shop');
        $this->createSale($tenantB, $locationB, '2026-12-05 10:00:00', [
            ['description' => 'B product', 'quantity' => '1.000', 'unit_price_net' => 5000, 'vat_rate_bp' => 2700, 'net_total' => 5000, 'vat_total' => 1350, 'gross_total' => 6350],
        ]);
        $this->createPurchase($tenantB, $locationB, 'B Supplier', '2026-12-06 10:00:00', 5000, 1350, 6350);

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->get(route('reports.index', $this->reportQuery()))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('sales.count', 0)
                ->where('purchases.count', 0)
                ->has('stock', 0));

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)
            ->get(route('reports.index', $this->reportQuery()))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('sales.count', 1)
                ->where('purchases.count', 1));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidPeriods(): iterable
    {
        yield 'start after end' => [['from' => '2026-12-31', 'to' => '2026-12-01']];
        yield 'longer than 366 days' => [['from' => '2024-01-01', 'to' => '2026-12-31']];
        yield 'invalid format' => [['from' => '2026/12/01']];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidPeriods')]
    public function test_an_invalid_period_is_rejected(array $query): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('reports.index', $query))
            ->assertStatus(422);
    }

    public function test_the_report_endpoint_returns_json(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->createSale($tenantId, $locationId, '2026-12-05 10:00:00', [
            ['description' => 'Coffee 500g', 'quantity' => '1.000', 'unit_price_net' => 1000, 'vat_rate_bp' => 2700, 'net_total' => 1000, 'vat_total' => 270, 'gross_total' => 1270],
        ]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('reports.index', $this->reportQuery()))
            ->assertOk()
            ->assertJsonPath('sales.gross_total', 1270)
            ->assertJsonPath('purchases.count', 0)
            ->assertJsonPath('period.from', '2026-12-01');
    }
}
