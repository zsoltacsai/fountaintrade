<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SaleDirectoryContractTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_find_returns_the_sale_with_lines_of_the_current_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId))
            ->assertRedirect(route('pos.index'));

        $saleId = (int) Sale::withoutTenantScope()->value('id');
        $data = $this->app->make(SaleDirectory::class)->find($saleId);

        $this->assertNotNull($data);
        $this->assertSame($tenantId, $data->tenantId);
        $this->assertSame($locationId, $data->locationId);
        $this->assertSame(1270, $data->grossTotal);
        $this->assertCount(1, $data->lines);
    }

    public function test_find_returns_null_for_a_sale_of_another_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)
            ->post(route('pos.store'), $this->salePayload($locationB))
            ->assertRedirect(route('pos.index'));

        $saleId = (int) Sale::withoutTenantScope()->value('id');
        $this->actAsTenant($tenantA);

        $this->assertNull($this->app->make(SaleDirectory::class)->find($saleId));
    }

    public function test_recent_is_scoped_to_the_current_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)
            ->post(route('pos.store'), $this->salePayload($locationB));

        $this->actAsTenant($tenantA);

        $this->assertSame([], $this->app->make(SaleDirectory::class)->recent());
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $directory = $this->app->make(SaleDirectory::class);

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $directory->recent();
    }

    public function test_between_returns_only_the_sales_of_the_period(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('pos.store'), $this->salePayload($locationId));

        $directory = $this->app->make(SaleDirectory::class);
        $today = CarbonImmutable::today();

        $this->assertCount(1, $directory->between($today, $today));
        $this->assertCount(0, $directory->between($today->subDays(7), $today->subDay()));
    }
}
