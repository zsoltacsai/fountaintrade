<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Purchasing\Contracts\PurchaseReportSource;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseReportSourceContractTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    public function test_receipts_are_listed_in_order_for_the_period_and_the_current_tenant_only(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($otherTenantId);

        $later = $this->insertReceipt($tenantId, $locationId, 'Later Supplier', '2026-12-10 08:00:00', 2000, 540, 2540);
        $earlier = $this->insertReceipt($tenantId, $locationId, null, '2026-12-02 08:00:00', 100, 27, 127);
        $this->insertReceipt($tenantId, $locationId, 'Old Supplier', '2026-11-30 23:59:59', 100, 27, 127);
        $this->insertReceipt($otherTenantId, $otherLocationId, 'Other Supplier', '2026-12-05 08:00:00', 100, 27, 127);
        $this->actAsTenant($tenantId);

        $receipts = $this->app->make(PurchaseReportSource::class)->receiptsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'));

        $this->assertSame([$earlier, $later], array_map(static fn ($receipt): int => $receipt->id, $receipts));
        $this->assertNull($receipts[0]->supplierName);
        $this->assertSame('Later Supplier', $receipts[1]->supplierName);
        $this->assertSame('2026-12-10', $receipts[1]->receivedAt->toDateString());
        $this->assertSame([2000, 540, 2540], [$receipts[1]->netTotal, $receipts[1]->vatTotal, $receipts[1]->grossTotal]);
    }

    public function test_every_receipt_carries_its_own_currency(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->insertReceipt($tenantId, $locationId, 'Euro Supplier', '2026-12-03 08:00:00', 100, 27, 127, 'EUR');
        $this->insertReceipt($tenantId, $locationId, 'Forint Supplier', '2026-12-04 08:00:00', 200, 54, 254);
        $this->actAsTenant($tenantId);

        $receipts = $this->app->make(PurchaseReportSource::class)->receiptsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'));

        $this->assertSame(['EUR', 'HUF'], array_map(static fn ($receipt): string => $receipt->currencyCode, $receipts));
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $source = $this->app->make(PurchaseReportSource::class);

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $source->receiptsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'));
    }

    private function insertReceipt(int $tenantId, int $locationId, ?string $supplierName, string $receivedAt, int $net, int $vat, int $gross, string $currency = 'HUF'): int
    {
        return (int) DB::table('purchasing_receipts')->insertGetId([
            'tenant_id' => $tenantId,
            'supplier_id' => null,
            'supplier_name' => $supplierName,
            'location_id' => $locationId,
            'currency_code' => $currency,
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $gross,
            'note' => null,
            'actor_id' => null,
            'received_at' => $receivedAt,
            'created_at' => $receivedAt,
            'updated_at' => $receivedAt,
        ]);
    }
}
