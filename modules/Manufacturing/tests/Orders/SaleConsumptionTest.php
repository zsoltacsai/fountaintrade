<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Contracts\AssemblableQuantity;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\SaleComponentResolver;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SaleConsumptionTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['manufacturing.boms', 'manufacturing.sale-consumption'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);

        foreach (['BREAD' => 'finished_good', 'FLOUR' => 'raw_material', 'YEAST' => 'raw_material'] as $sku => $type) {
            $this->createProduct($this->tenantId, $sku, $type);
        }
    }

    public function test_an_assemble_on_sale_product_resolves_to_its_components_with_loss_rounded_up(): void
    {
        $this->bom('assemble_on_sale');

        $lines = $this->app->make(SaleComponentResolver::class)->resolve($this->productId('BREAD'), '3');

        $this->assertNotNull($lines);
        $this->assertSame([$this->productId('FLOUR'), $this->productId('YEAST')], array_map(static fn ($line): int => $line->productId, $lines));
        $this->assertSame(['0.825', '0.011'], array_map(static fn ($line): string => $line->quantity, $lines));
    }

    public function test_a_make_to_stock_product_a_missing_bom_and_a_disabled_flag_resolve_to_nothing(): void
    {
        $resolver = $this->app->make(SaleComponentResolver::class);
        $this->assertNull($resolver->resolve($this->productId('BREAD'), '1'));

        $this->bom('make_to_stock');
        $this->assertNull($resolver->resolve($this->productId('BREAD'), '1'));
        $this->assertNull($this->app->make(AssemblableQuantity::class)->for($this->productId('BREAD'), $this->locationId));

        $this->bom('assemble_on_sale', true);
        $this->assertNotNull($resolver->resolve($this->productId('BREAD'), '1'));

        $this->disableFeature('manufacturing.sale-consumption');
        $this->assertNull($resolver->resolve($this->productId('BREAD'), '1'));
        $this->assertNull($this->app->make(AssemblableQuantity::class)->for($this->productId('BREAD'), $this->locationId));
    }

    public function test_the_sold_quantity_must_be_positive_and_valid(): void
    {
        $this->bom('assemble_on_sale');

        foreach (['0', '-1', 'abc', '1.2345'] as $quantity) {
            try {
                $this->app->make(SaleComponentResolver::class)->resolve($this->productId('BREAD'), $quantity);
                $this->fail('The quantity '.$quantity.' was accepted.');
            } catch (InvalidProduction $exception) {
                $this->assertSame('invalid_quantity', $exception->reason);
            }
        }
    }

    public function test_the_assemblable_quantity_follows_the_scarcest_component_and_ignores_expired_lots(): void
    {
        $this->bom('assemble_on_sale');
        $this->receive('FLOUR', '10');
        $this->receive('YEAST', '1');
        $assemblable = $this->app->make(AssemblableQuantity::class);

        $this->assertSame('36.363', $assemblable->for($this->productId('BREAD'), $this->locationId));
        $needed = $this->app->make(SaleComponentResolver::class)->resolve($this->productId('BREAD'), '36.363');
        $this->assertSame('10.000', $needed[0]->quantity);

        $this->receive('FLOUR', '4', [new StockLotQuantity('OLD', '2026-12-31', '4')]);
        DB::table('inventory_stock_lots')->where('lot_number', 'OLD')->update(['expires_on' => '2020-01-01']);
        $this->assertSame('36.363', $assemblable->for($this->productId('BREAD'), $this->locationId));

        $this->assertSame('0.000', $assemblable->for($this->productId('BREAD'), $this->createLocation($this->tenantId)));
    }

    public function test_both_services_refuse_a_workspace_without_the_manufacturing_entitlement(): void
    {
        [$startId] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($startId);
        $locationId = $this->createLocation($startId);
        $this->createProduct($startId, 'SET', 'finished_good');
        $this->createProduct($startId, 'PART', 'raw_material');
        $productId = (int) DB::table('catalog_products')->where('tenant_id', $startId)->where('sku', 'SET')->value('id');
        DB::table('manufacturing_boms')->insert(['tenant_id' => $startId, 'product_id' => $productId, 'version' => 1, 'status' => 'active', 'output_quantity' => '1.000', 'valid_from' => '2026-01-01', 'fulfilment' => 'assemble_on_sale', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNull($this->app->make(SaleComponentResolver::class)->resolve($productId, '1'));
        $this->assertNull($this->app->make(AssemblableQuantity::class)->for($productId, $locationId));
    }

    public function test_another_tenant_sees_nothing_of_the_bill_of_materials(): void
    {
        $this->bom('assemble_on_sale');
        $productId = $this->productId('BREAD');
        [$otherId] = $this->tenantWithMember();
        $this->actAsTenant($otherId);

        $this->assertNull($this->app->make(SaleComponentResolver::class)->resolve($productId, '1', CarbonImmutable::today()));
        $this->assertNull($this->app->make(AssemblableQuantity::class)->for($productId, $this->locationId));
    }

    private function bom(string $fulfilment, bool $newVersion = false): void
    {
        if ($newVersion) {
            $first = (int) DB::table('manufacturing_boms')->where('product_id', $this->productId('BREAD'))->value('id');
            $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.versions.store', $first))->assertCreated()->json('bom.id');
            $this->actingAs($this->owner)->putJson(route('manufacturing.boms.update', $id), $this->payload($fulfilment, '2026-12-12'))->assertOk();
        } else {
            $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->payload($fulfilment, '2026-01-01'))->assertCreated()->json('bom.id');
        }

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $fulfilment, string $validFrom): array
    {
        return $this->bomPayload('BREAD', [
            'output_quantity' => '2',
            'fulfilment' => $fulfilment,
            'valid_from' => $validFrom,
            'lines' => [
                ['component_sku' => 'FLOUR', 'quantity' => '0.5', 'loss_percent' => '10'],
                ['component_sku' => 'YEAST', 'quantity' => '0.007'],
            ],
        ]);
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function receive(string $sku, string $quantity, array $lots = []): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: $this->productId($sku), quantity: $quantity, reason: StockMovementReason::Receipt, lots: $lots));
    }

    private function productId(string $sku): int
    {
        return (int) DB::table('catalog_products')->where('sku', $sku)->value('id');
    }
}
