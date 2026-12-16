<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Privacy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Pos\Privacy\SaleTenantData;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SaleTenantDataTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_the_tenant_data_is_registered_as_source_and_eraser(): void
    {
        $this->assertContains(SaleTenantData::class, array_map(get_debug_type(...), iterator_to_array($this->app->tagged(TenantPersonalDataSource::SOURCE_TAG))));
        $this->assertContains(SaleTenantData::class, array_map(get_debug_type(...), iterator_to_array($this->app->tagged(TenantDataEraser::ERASER_TAG))));
    }

    public function test_the_export_lists_notes_return_reasons_and_conflict_personal_data(): void
    {
        [$tenantId] = $this->seedPersonalData();

        $records = $this->app->make(SaleTenantData::class)->collectForTenant($tenantId)->records;
        $kinds = array_column($records, 'record');

        $this->assertContains('sale', $kinds);
        $sales = array_values(array_filter($records, static fn (array $record): bool => $record['record'] === 'sale'));
        $this->assertNotNull($sales[0]['customer_id']);
        $this->assertContains('return', $kinds);
        $this->assertContains('offline_conflict', $kinds);
    }

    public function test_the_erasure_clears_notes_reasons_and_conflict_personal_data_but_keeps_the_documents(): void
    {
        [$tenantId] = $this->seedPersonalData();
        $otherTenantId = $this->otherTenantWithNote();

        $this->assertSame(1, DB::table('pos_sales')->where('tenant_id', $tenantId)->whereNotNull('customer_id')->count());

        $outcome = $this->app->make(SaleTenantData::class)->eraseTenant($tenantId);

        $this->assertGreaterThanOrEqual(3, $outcome->anonymized);
        $this->assertSame(0, DB::table('pos_sales')->where('tenant_id', $tenantId)->whereNotNull('customer_id')->count());
        $this->assertSame(1, DB::table('pos_sales')->where('tenant_id', $otherTenantId)->whereNotNull('customer_id')->count());
        $this->assertSame(0, DB::table('pos_sales')->where('tenant_id', $tenantId)->whereNotNull('note')->count());
        $this->assertSame(0, DB::table('pos_returns')->where('tenant_id', $tenantId)->whereNotNull('reason')->count());
        $this->assertSame(1, DB::table('pos_sales')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('pos_returns')->where('tenant_id', $tenantId)->count());

        $payload = (string) DB::table('pos_offline_conflicts')->where('tenant_id', $tenantId)->value('payload');
        $this->assertStringNotContainsString('conflict secret', $payload);
        $this->assertSame(1, DB::table('pos_sales')->where('tenant_id', $otherTenantId)->whereNotNull('note')->count());
    }

    /**
     * @return array{0: int}
     */
    private function seedPersonalData(): array
    {
        $this->travelTo('2026-12-08 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->enableFeature('pos.offline');
        $this->actAsTenant($tenantId);

        $customerId = $this->createCustomer($tenantId);

        $sale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['payment_method' => 'card', 'cash_received' => null, 'note' => 'sale secret', 'customer_id' => $customerId]))
            ->assertCreated();

        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => (int) $sale->json('sale.id')]), ['refund_method' => 'card', 'reason' => 'return secret'])
            ->assertCreated();

        [, $token] = $this->pairedDevice($tenantId, $locationId);
        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1, [
            'note' => 'conflict secret',
            'device_completed_at' => now()->addHours(2)->toIso8601String(),
        ]))->assertAccepted();

        return [$tenantId];
    }

    private function otherTenantWithNote(): int
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $customerId = $this->createCustomer($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['payment_method' => 'card', 'cash_received' => null, 'note' => 'keep me', 'customer_id' => $customerId]))
            ->assertCreated();

        return $tenantId;
    }
}
