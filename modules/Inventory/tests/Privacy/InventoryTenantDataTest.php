<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Privacy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Inventory\Contracts\StockTransferInput;
use FountainTrade\Inventory\Contracts\StockTransferLineInput;
use FountainTrade\Inventory\Contracts\StockTransfers;
use FountainTrade\Inventory\Privacy\InventoryTenantData;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InventoryTenantDataTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_the_tenant_export_lists_locations_and_free_text_notes_of_the_tenant_only(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $from = $this->createLocation($tenantId, ['code' => 'A', 'name' => 'Main shop', 'address_line1' => '1 Fo utca', 'city' => 'Budapest', 'postal_code' => '1011']);
        $to = $this->createLocation($tenantId, ['code' => 'B', 'name' => 'Second shop']);
        $otherLocation = $this->createLocation($otherTenant, ['code' => 'X', 'name' => 'Foreign shop']);
        [$productId] = $this->createProduct($tenantId, 'COF-1');
        [$otherProductId] = $this->createProduct($otherTenant, 'COF-1');

        $this->actAsTenant($tenantId);
        $this->app->make(StockLedger::class)->record(new StockMovementInput($from->id, $productId, '5', StockMovementReason::Receipt, note: 'Delivered by Kovacs Bela'));
        $this->app->make(StockTransfers::class)->transfer(new StockTransferInput($from->id, $to->id, [new StockTransferLineInput($productId, '2')], note: 'Moved by Szabo Anna'));
        $takes = $this->app->make(StockTakes::class);
        $takes->open($to->id, 'Counted by Nagy Eva');

        $this->actAsTenant($otherTenant);
        $this->app->forgetScopedInstances();
        $this->actAsTenant($otherTenant);
        $this->app->make(StockLedger::class)->record(new StockMovementInput($otherLocation->id, $otherProductId, '1', StockMovementReason::Receipt, note: 'Foreign note'));

        $export = $this->app->make(InventoryTenantData::class)->collectForTenant($tenantId);

        $this->assertSame('inventory', $export->source);
        $encoded = (string) json_encode($export->records);
        $this->assertStringContainsString('1 Fo utca', $encoded);
        $this->assertStringContainsString('Delivered by Kovacs Bela', $encoded);
        $this->assertStringContainsString('Moved by Szabo Anna', $encoded);
        $this->assertStringContainsString('Counted by Nagy Eva', $encoded);
        $this->assertStringNotContainsString('Foreign', $encoded);
    }

    public function test_the_source_is_registered_for_the_tenant_export(): void
    {
        $sources = iterator_to_array($this->app->tagged(TenantPersonalDataSource::SOURCE_TAG), false);

        $this->assertNotEmpty(array_filter($sources, static fn (object $source): bool => $source instanceof InventoryTenantData));
    }
}
