<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Boms;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Manufacturing\Import\BomReferenceGuard;
use FountainTrade\Manufacturing\Privacy\ManufacturingTenantData;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BomLifecycleDataTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    public function test_the_tenant_purge_and_the_privacy_eraser_cover_the_bom_data(): void
    {
        $this->enableFeature('manufacturing.boms');
        [$tenantId, $owner] = $this->tenantWithMember();
        [$otherId, $other] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $bread = $this->createProduct($tenantId, 'BREAD', 'finished_good');
        $flour = $this->createProduct($tenantId, 'FLOUR');
        $payload = $this->bomPayload('BREAD', ['name' => 'Secret recipe', 'note' => 'Call Anna', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '1', 'note' => 'Anna knows', 'substitutes' => []]]]);
        $this->actingAs($owner)->postJson(route('manufacturing.boms.store'), $payload)->assertCreated();
        $this->actAsTenant($otherId);
        $this->createProduct($otherId, 'OWN', 'finished_good');
        $this->createProduct($otherId, 'OWNPART');
        $this->actingAs($other)->postJson(route('manufacturing.boms.store'), $this->bomPayload('OWN', ['lines' => [['component_sku' => 'OWNPART', 'quantity' => '1']]]))->assertCreated();

        $export = $this->app->make(ManufacturingTenantData::class)->collectForTenant($tenantId);
        $this->assertCount(2, $export->records);
        $this->assertSame('Anna knows', $export->records[1]['note']);

        $outcome = $this->app->make(ManufacturingTenantData::class)->eraseTenant($tenantId);
        $this->assertSame(2, $outcome->anonymized);
        $this->assertSame(0, DB::table('manufacturing_boms')->where('tenant_id', $tenantId)->whereNotNull('note')->count());
        $this->assertSame(0, DB::table('manufacturing_bom_lines')->where('tenant_id', $tenantId)->whereNotNull('note')->count());

        $this->actAsTenant($tenantId);
        $guard = $this->app->make(BomReferenceGuard::class);
        $this->assertTrue($guard->isReferenced('products', $flour));
        $this->assertTrue($guard->isReferenced('products', $bread));
        $this->assertFalse($guard->isReferenced('suppliers', $flour));

        $this->app->make(TenantDataPurge::class)->purge($tenantId);

        $this->assertSame(0, DB::table('manufacturing_boms')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('manufacturing_bom_lines')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('manufacturing_boms')->where('tenant_id', $otherId)->count());
    }
}
