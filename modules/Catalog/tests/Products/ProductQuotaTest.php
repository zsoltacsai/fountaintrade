<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductQuotaTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_the_manual_form_respects_the_product_limit_of_the_plan(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');
        $this->app->make(Entitlements::class)->setLimitOverrideForTenant($tenantId, 'products', 2, actor: 'test');
        $this->createProduct($tenantId, ['sku' => 'Q-1']);
        $this->actAsTenant($tenantId);
        $payload = static fn (string $sku): array => ['sku' => $sku, 'name' => $sku, 'type' => ProductType::FinishedGood->value];

        $this->actingAs($manager)->postJson(route('catalog.products.store'), $payload('Q-2'))->assertCreated();
        $this->actingAs($manager)->postJson(route('catalog.products.store'), $payload('Q-3'))
            ->assertUnprocessable()->assertJsonValidationErrors('sku');

        $this->assertDatabaseMissing('catalog_products', ['sku' => 'Q-3']);
    }

    public function test_archiving_frees_a_slot_and_restoring_needs_room(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');
        $this->app->make(Entitlements::class)->setLimitOverrideForTenant($tenantId, 'products', 1, actor: 'test');
        $first = $this->createProduct($tenantId, ['sku' => 'Q-1']);
        $this->actAsTenant($tenantId);
        $payload = ['sku' => 'Q-2', 'name' => 'Second', 'type' => ProductType::FinishedGood->value];

        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $first->id]))->assertOk();
        $this->actingAs($manager)->postJson(route('catalog.products.store'), $payload)->assertCreated();
        $this->actingAs($manager)->postJson(route('catalog.products.restore', ['product' => $first->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('product');
    }

    public function test_editing_an_existing_product_is_not_blocked_by_a_full_plan(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');
        $this->app->make(Entitlements::class)->setLimitOverrideForTenant($tenantId, 'products', 1, actor: 'test');
        $product = $this->createProduct($tenantId, ['sku' => 'Q-1']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), ['sku' => 'Q-1', 'name' => 'Renamed', 'type' => ProductType::FinishedGood->value])->assertOk();
    }
}
