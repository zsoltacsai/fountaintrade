<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Purchasing\Contracts\OpenPurchaseOrders;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OpenPurchaseOrdersContractTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    public function test_only_ordered_and_partially_received_orders_of_the_current_tenant_are_open(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($otherTenantId);

        foreach (['draft', 'ordered', 'partially_received', 'received', 'cancelled', 'closed_short'] as $number => $status) {
            $this->insertOrder($tenantId, $locationId, $number + 1, $status);
        }

        $this->insertOrder($otherTenantId, $otherLocationId, 1, 'ordered');
        $this->actAsTenant($tenantId);

        $this->assertSame(2, $this->app->make(OpenPurchaseOrders::class)->count());
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $orders = $this->app->make(OpenPurchaseOrders::class);

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $orders->count();
    }

    private function insertOrder(int $tenantId, int $locationId, int $number, string $status): void
    {
        DB::table('purchasing_orders')->insert([
            'tenant_id' => $tenantId,
            'number' => $number,
            'status' => $status,
            'supplier_id' => null,
            'supplier_name' => 'Supplier Co.',
            'location_id' => $locationId,
            'currency_code' => 'HUF',
            'net_total' => 100,
            'vat_total' => 27,
            'gross_total' => 127,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
