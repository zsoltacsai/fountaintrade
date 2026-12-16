<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Offline\DeviceRegistry;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OfflineManualLineTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private int $tenantId;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 12:00:00');
        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->enableFeature('pos.offline');
    }

    public function test_a_manual_line_from_a_cashier_device_is_accepted_when_no_approval_is_required(): void
    {
        [, $token] = $this->deviceOf(SystemRole::Cashier);

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))->assertCreated();

        $this->assertSame(1, DB::table('pos_sales')->count());
    }

    public function test_a_manual_line_from_a_cashier_device_is_a_conflict_when_approval_is_required(): void
    {
        [, $token] = $this->deviceOf(SystemRole::Cashier);
        $this->requireApproval();

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'invalid_sale');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame('manual_line_forbidden', DB::table('pos_offline_conflicts')->value('detail'));
    }

    public function test_a_manager_device_may_send_manual_lines_when_approval_is_required(): void
    {
        [, $token] = $this->deviceOf(SystemRole::Manager);
        $this->requireApproval();

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))->assertCreated();
    }

    public function test_a_catalogue_line_from_a_cashier_device_is_not_a_manual_line(): void
    {
        [, $token] = $this->deviceOf(SystemRole::Cashier);
        $this->requireApproval();
        $productId = $this->createProduct($this->tenantId, ['sku' => 'CAT-1']);
        $this->setStock($this->tenantId, $this->locationId, $productId, '5');

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1, ['lines' => [[
            'product_sku' => 'CAT-1',
            'quantity' => '1',
            'unit_price' => '1000',
            'vat_rate_code' => 'standard',
        ]]]))->assertCreated();
    }

    /**
     * @return array{0: Device, 1: string}
     */
    private function deviceOf(SystemRole $role): array
    {
        $this->actAsTenant($this->tenantId);
        $registry = $this->app->make(DeviceRegistry::class);

        [, $code] = $registry->register('Till', $this->locationId, $this->addTenantMember($this->tenantId, $role)->id);
        $paired = $registry->pair($code);
        $this->assertNotNull($paired);

        return [$paired[0], $paired[1]];
    }

    private function requireApproval(): void
    {
        $this->actAsTenant($this->tenantId);
        $this->app->make(PosSettings::class)->set(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL, true);
    }
}
