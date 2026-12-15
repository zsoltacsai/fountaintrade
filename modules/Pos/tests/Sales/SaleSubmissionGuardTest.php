<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Http\Middleware\GuardSaleSubmission;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SaleSubmissionGuardTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_the_same_sale_key_records_only_one_sale(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $key = (string) Str::uuid();

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId), [GuardSaleSubmission::HEADER => $key])
            ->assertRedirect(route('pos.index'))
            ->assertSessionHasNoErrors();

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId), [GuardSaleSubmission::HEADER => $key])
            ->assertSessionHasErrors('sale');

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId), [GuardSaleSubmission::HEADER => $key])
            ->assertStatus(409);

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_a_rejected_sale_releases_its_key_so_the_cashier_can_correct_and_retry(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $key = (string) Str::uuid();

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId, ['cash_received' => '10']), [GuardSaleSubmission::HEADER => $key])
            ->assertSessionHasErrors('cash_received');

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId, ['cash_received' => '5000']), [GuardSaleSubmission::HEADER => $key])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_requests_without_a_key_behave_as_before(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('pos.store'), $this->salePayload($locationId))->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('pos.store'), $this->salePayload($locationId))->assertSessionHasNoErrors();

        $this->assertSame(2, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_a_key_is_only_valid_for_its_own_user(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $cashier = $this->addTenantMember($tenantId, SystemRole::Cashier);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $key = (string) Str::uuid();

        $this->actingAs($manager)->post(route('pos.store'), $this->salePayload($locationId), [GuardSaleSubmission::HEADER => $key])->assertSessionHasNoErrors();
        $this->actingAs($cashier)->post(route('pos.store'), $this->salePayload($locationId), [GuardSaleSubmission::HEADER => $key])->assertSessionHasNoErrors();

        $this->assertSame(2, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }
}
