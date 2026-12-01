<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Reports;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReportExportTest extends TestCase
{
    use InteractsWithReportTenants;
    use RefreshDatabase;

    public function test_the_sales_csv_contains_the_daily_rows_and_the_total(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->createSale($tenantId, $locationId, '2026-12-05 10:00:00', [
            ['description' => 'Coffee 500g', 'quantity' => '1.000', 'unit_price_net' => 1200, 'vat_rate_bp' => 2700, 'net_total' => 1200, 'vat_total' => 324, 'gross_total' => 1524],
        ]);
        $this->createSale($tenantId, $locationId, '2026-12-06 10:00:00', [
            ['description' => 'Coffee 500g', 'quantity' => '1.000', 'unit_price_net' => 500, 'vat_rate_bp' => 2700, 'net_total' => 500, 'vat_total' => 135, 'gross_total' => 635],
        ]);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => 'sales']))
            ->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();

        $this->assertStringContainsString('date;sales;net;vat;gross', $csv);
        $this->assertStringContainsString('2026-12-05;1;1200;324;1524', $csv);
        $this->assertStringContainsString('2026-12-06;1;500;135;635', $csv);
        $this->assertStringContainsString('TOTAL;2;1700;459;2159', $csv);
    }

    public function test_the_purchases_csv_contains_the_receipts(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->createPurchase($tenantId, $locationId, 'Bean Supplier', '2026-12-10 08:00:00', 2000, 540, 2540);
        $this->actAsTenant($tenantId);

        $csv = $this->actingAs($manager)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => 'purchases']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('receipt;supplier;received_at;net;vat;gross', $csv);
        $this->assertStringContainsString('Bean Supplier', $csv);
        $this->assertStringContainsString('2026-12-10;2000;540;2540', $csv);
    }

    public function test_the_stock_csv_contains_the_levels(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, 'COF-500', 'Coffee 500g');
        $this->createStockLevel($tenantId, $locationId, $productId, '5.000');
        $this->actAsTenant($tenantId);

        $csv = $this->actingAs($manager)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => 'stock']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('location;sku;product;quantity', $csv);
        $this->assertStringContainsString('"Main shop";COF-500;"Coffee 500g";5.000', $csv);
    }

    public function test_the_export_is_scoped_to_the_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB, 'B shop');
        $this->createPurchase($tenantB, $locationB, 'Foreign Supplier', '2026-12-10 08:00:00', 2000, 540, 2540);
        $this->actAsTenant($tenantA);

        $csv = $this->actingAs($managerA)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => 'purchases']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringNotContainsString('Foreign Supplier', $csv);
    }

    public function test_an_accountant_can_export_but_a_cashier_cannot(): void
    {
        [$accountantTenant, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($accountantTenant);

        $this->actingAs($accountant)
            ->get(route('reports.export', ['report' => 'stock']))
            ->assertOk();

        [$cashierTenant, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($cashierTenant);

        $this->actingAs($cashier)
            ->get(route('reports.export', ['report' => 'stock']))
            ->assertForbidden();
    }

    public function test_an_unknown_report_slug_is_not_found(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('reports.export', ['report' => 'unknown']))
            ->assertNotFound();
    }

    public function test_an_invalid_period_blocks_the_export(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('reports.export', ['report' => 'sales', 'from' => '2026-12-31', 'to' => '2026-12-01']))
            ->assertStatus(422);
    }

    public function test_purchases_and_stock_csv_neutralize_formula_cells(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId, '=cmd()');
        $productId = $this->createProduct($tenantId, '+1+1', '@SUM(A1:A2)');
        $this->createStockLevel($tenantId, $locationId, $productId, '3.000');
        $this->createPurchase($tenantId, $locationId, '=cmd()', '2026-12-10 08:00:00', 1000, 270, 1270);
        $this->createPurchase($tenantId, $locationId, ' +1+1', '2026-12-11 08:00:00', 1000, 270, 1270);
        $this->createPurchase($tenantId, $locationId, '@SUM(1,1)', '2026-12-12 08:00:00', 1000, 270, 1270);
        $this->createPurchase($tenantId, $locationId, "\t-1+1", '2026-12-13 08:00:00', 1000, 270, 1270);
        $this->actAsTenant($tenantId);

        $purchasesCsv = $this->actingAs($manager)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => 'purchases']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString(";'=cmd();2026-12-10;", $purchasesCsv);
        $this->assertStringContainsString(";\x22' +1+1\x22;2026-12-11;", $purchasesCsv);
        $this->assertStringContainsString(";'@SUM(1,1);2026-12-12;", $purchasesCsv);
        $this->assertStringContainsString(";\x22'\t-1+1\x22;2026-12-13;", $purchasesCsv);

        $stockCsv = $this->actingAs($manager)
            ->get(route('reports.export', [...$this->reportQuery(), 'report' => 'stock']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString("'=cmd();'+1+1;'@SUM(A1:A2);3.000", $stockCsv);
    }
}
