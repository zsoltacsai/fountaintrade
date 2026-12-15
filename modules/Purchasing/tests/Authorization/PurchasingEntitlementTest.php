<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PurchasingEntitlementTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_a_tenant_without_a_plan_cannot_reach_any_purchasing_route(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager, null);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('purchasing.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('purchasing.suppliers.store'), $this->supplierPayload())->assertForbidden();
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location]))->assertForbidden();
        $this->actingAs($manager)->getJson(route('purchasing.orders.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->assertForbidden();

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
        $this->assertSame(1, Supplier::withoutTenantScope()->count());
    }

    public function test_a_start_plan_tenant_is_refused_and_a_business_plan_tenant_is_served(): void
    {
        [$startTenant, $startManager] = $this->tenantWithMember(SystemRole::Manager, PlanSlug::Start);
        $this->actAsTenant($startTenant);
        $this->actingAs($startManager)->getJson(route('purchasing.index'))->assertForbidden();
        $this->actingAs($startManager)->getJson(route('purchasing.orders.index'))->assertForbidden();

        [$businessTenant, $businessManager] = $this->tenantWithMember(SystemRole::Manager, PlanSlug::Business);
        $this->actAsTenant($businessTenant);
        $this->actingAs($businessManager)->getJson(route('purchasing.index'))->assertOk();
        $this->actingAs($businessManager)->getJson(route('purchasing.orders.index'))->assertOk();
    }

    public function test_the_order_routes_also_need_the_order_feature_of_the_plan(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager, PlanSlug::Business);
        $this->actAsTenant($tenantId);
        $this->app->make(Entitlements::class)->setFeatureOverrideForTenant($tenantId, 'purchasing.orders', false);

        $this->actingAs($manager)->getJson(route('purchasing.index'))->assertOk();
        $this->actingAs($manager)->getJson(route('purchasing.orders.index'))->assertForbidden();
    }
}
