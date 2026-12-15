<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleLine;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CatalogPricingTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{0: array<string, string>}>
     */
    public static function tamperedLines(): iterable
    {
        yield 'lower price' => [['unit_price' => '1']];
        yield 'higher price' => [['unit_price' => '9999']];
        yield 'other basis' => [['price_basis' => 'net']];
        yield 'other vat rate' => [['vat_rate_code' => 'reduced_2']];
    }

    /**
     * @param  array<string, string>  $change
     */
    #[DataProvider('tamperedLines')]
    public function test_a_changed_price_basis_or_vat_rate_in_the_request_is_rejected(array $change): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $this->pricedProduct($tenantId, $locationId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['lines' => [$this->line($change)]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('lines');

        $this->assertSame(0, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_a_catalog_product_is_recorded_at_the_catalog_price_and_vat_rate(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $this->pricedProduct($tenantId, $locationId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['lines' => [$this->line(['quantity' => '2'])]]))
            ->assertCreated();

        $sale = Sale::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail();
        $line = SaleLine::withoutTenantScope()->where('sale_id', $sale->id)->firstOrFail();

        $this->assertSame(998, $sale->gross_total);
        $this->assertSame('standard', $line->vat_rate_code);
        $this->assertFalse($line->is_manual);
    }

    public function test_the_request_price_is_only_a_hint_while_the_flag_is_off(): void
    {
        [$tenantId, $manager, $locationId] = $this->till(enableFlag: false);
        $this->pricedProduct($tenantId, $locationId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['lines' => [$this->line(['unit_price' => '100'])]]))
            ->assertCreated();

        $this->assertSame(100, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail()->gross_total);
    }

    public function test_a_product_without_a_catalog_price_takes_the_cashier_price_as_a_manual_price(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $this->pricedProduct($tenantId, $locationId, 'NOPRICE', null);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['lines' => [$this->line(['product_sku' => 'NOPRICE', 'unit_price' => '250'])]]))
            ->assertCreated();

        $sale = Sale::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail();
        $line = SaleLine::withoutTenantScope()->where('sale_id', $sale->id)->firstOrFail();

        $this->assertTrue($line->is_manual);
        $this->assertNotNull($line->product_id);
    }

    public function test_a_manual_price_needs_the_manual_line_approval_when_the_workspace_requires_it(): void
    {
        [$tenantId, , $locationId] = $this->till();
        $cashier = $this->addTenantMember($tenantId, SystemRole::Cashier);
        $this->actAsTenant($tenantId);
        $this->app->make(PosSettings::class)->set(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL, true);
        $this->pricedProduct($tenantId, $locationId, 'NOPRICE', null);

        $this->actingAs($cashier)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['lines' => [$this->line(['product_sku' => 'NOPRICE', 'unit_price' => '250'])]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('lines');

        $this->assertSame(0, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_the_quote_uses_the_catalog_price_and_flags_a_stale_line(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $this->pricedProduct($tenantId, $locationId);

        $fresh = $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => [$this->line()]])
            ->assertOk();
        $fresh->assertJsonPath('lines.0.price_mismatch', false)->assertJsonPath('gross_total', 499);

        $stale = $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => [$this->line(['unit_price' => '1'])]])
            ->assertOk();
        $stale->assertJsonPath('lines.0.price_mismatch', true)
            ->assertJsonPath('lines.0.unit_price', '499')
            ->assertJsonPath('gross_total', 499);
    }

    /**
     * @param  array<string, string>  $change
     * @return array<string, string|null>
     */
    private function line(array $change = []): array
    {
        return array_replace([
            'product_sku' => 'COLA-05',
            'description' => null,
            'quantity' => '1',
            'unit_price' => '499',
            'vat_rate_code' => 'standard',
            'price_basis' => 'gross',
        ], $change);
    }

    private function pricedProduct(int $tenantId, int $locationId, string $sku = 'COLA-05', ?int $grossPrice = 499): int
    {
        $productId = $this->createProduct($tenantId, [
            'sku' => $sku,
            'name' => 'Cola',
            'price_currency' => 'HUF',
            'sale_price_gross' => $grossPrice,
            'vat_rate_code' => $grossPrice === null ? null : 'standard',
        ]);
        $this->setStock($tenantId, $locationId, $productId, '50.000');

        return $productId;
    }

    /**
     * @return array{0: int, 1: User, 2: int}
     */
    private function till(bool $enableFlag = true): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Premium);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        if ($enableFlag) {
            $this->enableFeature('pos.barcode-sale');
        }

        return [$tenantId, $manager, $locationId];
    }
}
