<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Events;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Events\StockChanged;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

final class InventoryEventTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithInventoryTenants;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh');
        Artisan::call('ft:migrate', ['--contract' => true, '--all' => true]);
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        RefreshDatabaseState::$migrated = true;
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_a_rolled_back_location_creation_leaves_no_location_and_no_event_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->runAndRollBack(function () use ($manager): void {
            $this->actingAs($manager)->post(route('inventory.locations.store'), [
                'code' => 'ROLLBACK-1',
                'name' => 'Rolled back shop',
            ]);
        });

        $this->assertDatabaseMissing('inventory_locations', ['code' => 'ROLLBACK-1']);
        $this->assertDatabaseMissing('core_audit_logs', [
            'action' => 'inventory.location.created',
            'tenant_id' => $tenantId,
        ]);
    }

    public function test_a_committed_location_creation_writes_the_event_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('inventory.locations.store'), [
            'code' => 'COMMIT-1',
            'name' => 'Committed shop',
        ]);

        $location = Location::query()->where('code', 'COMMIT-1')->firstOrFail();

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'inventory.location.created',
            'tenant_id' => $tenantId,
            'subject_type' => 'inventory_location',
            'subject_id' => $location->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_rolled_back_location_update_leaves_no_event_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['code' => 'UPD-1', 'name' => 'Original name']);
        $this->actAsTenant($tenantId);

        $this->runAndRollBack(function () use ($manager, $location): void {
            $this->actingAs($manager)->put(route('inventory.locations.update', ['location' => $location->id]), [
                'code' => 'UPD-1',
                'name' => 'Rolled back name',
            ]);
        });

        $this->assertSame('Original name', $location->refresh()->name);
        $this->assertDatabaseMissing('core_audit_logs', [
            'action' => 'inventory.location.updated',
            'subject_id' => $location->id,
        ]);
    }

    public function test_a_committed_location_update_writes_the_event_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['code' => 'UPD-2', 'name' => 'Original name']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->put(route('inventory.locations.update', ['location' => $location->id]), [
            'code' => 'UPD-2',
            'name' => 'Committed name',
        ]);

        $this->assertSame('Committed name', $location->refresh()->name);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'inventory.location.updated',
            'tenant_id' => $tenantId,
            'subject_id' => $location->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_rolled_back_location_deletion_keeps_the_location_and_writes_no_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['code' => 'DEL-1', 'active' => false]);
        $this->actAsTenant($tenantId);

        $this->runAndRollBack(function () use ($manager, $location): void {
            $this->actingAs($manager)->delete(route('inventory.locations.destroy', ['location' => $location->id]));
        });

        $this->assertNotNull(Location::query()->find($location->id));
        $this->assertDatabaseMissing('core_audit_logs', [
            'action' => 'inventory.location.deleted',
            'subject_id' => $location->id,
        ]);
    }

    public function test_a_committed_location_deletion_writes_the_event_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId, ['code' => 'DEL-2', 'active' => false]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->delete(route('inventory.locations.destroy', ['location' => $location->id]));

        $this->assertNull(Location::query()->find($location->id));
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'inventory.location.deleted',
            'tenant_id' => $tenantId,
            'subject_id' => $location->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_rolled_back_stock_movement_leaves_no_movement_level_or_audit(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);

        $this->runAndRollBack(static function () use ($ledger, $location, $productId): void {
            $ledger->record(new StockMovementInput(
                locationId: $location->id,
                productId: $productId,
                quantity: '2.5',
                reason: StockMovementReason::Receipt,
            ));
        });

        $this->assertDatabaseCount('inventory_stock_movements', 0);
        $this->assertDatabaseCount('inventory_stock_levels', 0);
        $this->assertDatabaseMissing('core_audit_logs', ['action' => 'inventory.stock.changed']);
    }

    public function test_a_committed_stock_movement_writes_the_event_audit_with_the_quantities(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);

        $movement = $ledger->record(new StockMovementInput(
            locationId: $location->id,
            productId: $productId,
            quantity: '2.5',
            reason: StockMovementReason::Receipt,
            actorId: 7,
        ));

        $entry = DB::table('core_audit_logs')
            ->where('action', 'inventory.stock.changed')
            ->where('subject_id', $movement->id)
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame('inventory_stock_movement', $entry->subject_type);
        $this->assertSame($tenantId, $entry->tenant_id);
        $this->assertSame(7, $entry->actor_id);

        $context = json_decode((string) $entry->context, true);

        $this->assertIsArray($context);
        $this->assertSame('0.000', $context['quantity_before']);
        $this->assertSame('2.500', $context['quantity_after']);
        $this->assertSame('2.500', $context['quantity_delta']);
        $this->assertSame('receipt', $context['reason']);
    }

    public function test_the_location_created_event_waits_for_the_outer_commit_and_fires_once(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        Event::fake([LocationCreated::class]);

        DB::transaction(function () use ($manager): void {
            $this->actingAs($manager)->post(route('inventory.locations.store'), [
                'code' => 'OUTER-1',
                'name' => 'Outer shop',
            ]);

            Event::assertNotDispatched(LocationCreated::class);
        });

        Event::assertDispatchedTimes(LocationCreated::class, 1);
        $this->assertDatabaseHas('inventory_locations', ['code' => 'OUTER-1']);
    }

    public function test_a_rolled_back_location_creation_dispatches_no_event_and_leaves_no_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        Event::fake([LocationCreated::class]);

        $this->runAndRollBack(function () use ($manager): void {
            $this->actingAs($manager)->post(route('inventory.locations.store'), [
                'code' => 'ROLLBACK-OUTER-1',
                'name' => 'Rolled back shop',
            ]);
        });

        Event::assertNotDispatched(LocationCreated::class);
        $this->assertDatabaseMissing('inventory_locations', ['code' => 'ROLLBACK-OUTER-1']);
        $this->assertDatabaseMissing('core_audit_logs', [
            'action' => 'inventory.location.created',
            'tenant_id' => $tenantId,
        ]);
    }

    public function test_the_stock_changed_event_waits_for_the_outer_commit_and_fires_once(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);
        Event::fake([StockChanged::class]);

        DB::transaction(static function () use ($ledger, $location, $productId): void {
            $ledger->record(new StockMovementInput(
                locationId: $location->id,
                productId: $productId,
                quantity: '1.5',
                reason: StockMovementReason::Receipt,
            ));

            Event::assertNotDispatched(StockChanged::class);
        });

        Event::assertDispatchedTimes(StockChanged::class, 1);
        $this->assertDatabaseHas('inventory_stock_levels', ['quantity' => '1.500']);
    }

    public function test_a_rolled_back_stock_movement_dispatches_no_event_and_leaves_no_audit(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        [$productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $ledger = $this->app->make(StockLedger::class);
        Event::fake([StockChanged::class]);

        $this->runAndRollBack(static function () use ($ledger, $location, $productId): void {
            $ledger->record(new StockMovementInput(
                locationId: $location->id,
                productId: $productId,
                quantity: '1.5',
                reason: StockMovementReason::Receipt,
            ));
        });

        Event::assertNotDispatched(StockChanged::class);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
        $this->assertDatabaseMissing('core_audit_logs', ['action' => 'inventory.stock.changed']);
    }

    private function runAndRollBack(callable $callback): void
    {
        try {
            DB::transaction(static function () use ($callback): void {
                $callback();

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }
    }
}
