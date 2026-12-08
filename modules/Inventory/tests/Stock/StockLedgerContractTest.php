<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StockLedgerContractTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_the_container_resolves_the_inventory_contracts(): void
    {
        $this->assertInstanceOf(StockLedger::class, $this->app->make(StockLedger::class));
        $this->assertInstanceOf(LocationDirectory::class, $this->app->make(LocationDirectory::class));
    }

    public function test_the_ledger_records_and_reads_a_level(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);

        $recorded = $ledger->record(new StockMovementInput(
            locationId: $location->id,
            productId: $productId,
            quantity: '2.5',
            reason: StockMovementReason::Receipt,
            note: 'Opening stock',
        ));

        $this->assertSame('2.500', $recorded->quantity);
        $this->assertSame('receipt', $recorded->reason->value);
        $this->assertSame('2.500', $ledger->level($location->id, $productId)?->quantity);
        $this->assertCount(1, $ledger->levelsAt($location->id));
        $this->assertCount(1, $ledger->history($location->id, $productId));
        $this->assertSame($tenantId, $recorded->tenantId);
    }

    public function test_an_issue_may_take_the_level_below_zero_only_when_negative_stock_is_allowed(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);

        $ledger->record(new StockMovementInput($location->id, $productId, '1', StockMovementReason::Receipt));

        try {
            $ledger->record(new StockMovementInput($location->id, $productId, '-3', StockMovementReason::Issue));
            $this->fail('The default ledger behaviour must reject a negative level.');
        } catch (InsufficientStock) {
            $this->assertSame('1.000', $ledger->level($location->id, $productId)?->quantity);
        }

        $ledger->record(new StockMovementInput($location->id, $productId, '-3', StockMovementReason::Issue, allowNegative: true));

        $this->assertSame('-2.000', $ledger->level($location->id, $productId)?->quantity);
    }

    public function test_the_ledger_keeps_a_single_level_row_for_repeated_movements(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);

        $ledger->record(new StockMovementInput($location->id, $productId, '1', StockMovementReason::Receipt));
        $ledger->record(new StockMovementInput($location->id, $productId, '2', StockMovementReason::Receipt));

        $this->assertSame('3.000', $ledger->level($location->id, $productId)?->quantity);
        $this->assertCount(1, $ledger->levelsAt($location->id));
        $this->assertCount(2, $ledger->history($location->id, $productId));
    }

    public function test_the_ledger_rejects_a_product_outside_the_catalogue(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->expectException(ProductNotInCatalog::class);

        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            locationId: $location->id,
            productId: 999,
            quantity: '1',
            reason: StockMovementReason::Receipt,
        ));
    }

    public function test_the_ledger_rejects_an_inactive_location(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['active' => false]);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->expectException(InactiveLocation::class);

        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            locationId: $location->id,
            productId: $productId,
            quantity: '1',
            reason: StockMovementReason::Receipt,
        ));
    }

    public function test_the_location_directory_lists_and_finds_locations(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['code' => 'DIR-1', 'name' => 'Directory shop']);
        $this->actAsTenant($tenantId);
        $directory = $this->app->make(LocationDirectory::class);

        $found = $directory->find($location->id);

        $this->assertNotNull($found);
        $this->assertSame('DIR-1', $found->code);
        $this->assertSame($tenantId, $found->tenantId);
        $this->assertNull($directory->find(999));
        $this->assertCount(1, $directory->all());
        $this->assertSame('Directory shop', $directory->all()[0]->name);
    }

    public function test_the_contracts_require_a_tenant_context(): void
    {
        $ledger = $this->app->make(StockLedger::class);
        $directory = $this->app->make(LocationDirectory::class);
        $this->app->make(ManagesTenantContext::class)->clear();

        try {
            $directory->all();
            $this->fail('The location directory should require a tenant context.');
        } catch (MissingTenantContext) {
        }

        $this->expectException(MissingTenantContext::class);
        $ledger->level(1, 1);
    }
}
