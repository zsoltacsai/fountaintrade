<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use App\Models\User;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CashWriteRaceTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithCashTenants;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The concurrency test needs a MariaDB or MySQL server.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::purge('second');
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_a_register_created_by_another_connection_mid_request_is_reported_not_a_server_error(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('insert into `cash_registers`', function () use ($tenantId, $locationId): void {
            DB::connection('second')->table('cash_registers')->insert([
                'tenant_id' => $tenantId,
                'location_id' => $locationId,
                'name' => 'Raced',
                'currency_code' => 'HUF',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($manager)
            ->postJson(route('cash.registers.store'), ['location_id' => $locationId, 'name' => 'Front desk'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location_id');

        $this->assertSame(1, DB::table('cash_registers')->where('tenant_id', $tenantId)->count());
        $this->assertSame('Raced', DB::table('cash_registers')->where('tenant_id', $tenantId)->value('name'));
    }

    public function test_a_pos_sale_recorded_by_another_connection_mid_request_is_replayed_not_duplicated(): void
    {
        [$tenantId, $manager, $cash, $locationA, $sessionB] = $this->twoOpenRegisters();
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('insert into `cash_movements`', function () use ($tenantId, $sessionB): void {
            $this->insertRacedSale($tenantId, $sessionB, '#77', 500);
        });

        $movement = $cash->recordSale($locationA, '1000', '#77', $manager->id);

        $this->assertNotNull($movement);
        $this->assertSame(500, $movement->amount);
        $this->assertSame(1, DB::table('cash_movements')->where('tenant_id', $tenantId)->where('reference', '#77')->count());
        $this->assertSame(10000, (int) DB::table('cash_sessions')->where('tenant_id', $tenantId)->orderBy('id')->value('expected_cash'));
    }

    public function test_a_manual_sale_reference_taken_by_another_connection_mid_request_is_a_validation_error(): void
    {
        [$tenantId, $manager, , , $sessionB, $sessionA] = $this->twoOpenRegisters();
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('insert into `cash_movements`', function () use ($tenantId, $sessionB): void {
            $this->insertRacedSale($tenantId, $sessionB, '#78', 500);
        });

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), ['session_id' => $sessionA, 'type' => 'sale', 'amount' => '1000', 'reference' => '78'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reference');

        $this->assertSame(1, DB::table('cash_movements')->where('tenant_id', $tenantId)->where('reference', '#78')->count());
        $this->assertSame(10000, (int) DB::table('cash_sessions')->where('id', $sessionA)->value('expected_cash'));
    }

    public function test_a_movement_with_the_same_key_committed_by_another_connection_before_the_lock_is_replayed(): void
    {
        [$tenantId, $manager, $cash, , , $sessionA] = $this->twoOpenRegisters();
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('for update', function () use ($tenantId, $sessionA): void {
            $this->insertRacedKeyedMovement($tenantId, $sessionA, 'race-key-0001', 'in', 500, 'top-up');
        });

        $movement = $cash->recordMovement($sessionA, CashMovementType::In, '500', 'top-up', $manager->id, null, null, 'race-key-0001');

        $this->assertSame(500, $movement->amount);
        $this->assertSame(1, DB::table('cash_movements')->where('tenant_id', $tenantId)->where('operation_key', 'race-key-0001')->count());
        $this->assertSame(10000, (int) DB::table('cash_sessions')->where('id', $sessionA)->value('expected_cash'));
    }

    public function test_a_movement_with_the_same_key_committed_before_the_session_was_closed_is_still_replayed(): void
    {
        [$tenantId, $manager, $cash, , , $sessionA] = $this->twoOpenRegisters();
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('for update', function () use ($tenantId, $sessionA): void {
            $this->insertRacedKeyedMovement($tenantId, $sessionA, 'race-key-0002', 'in', 500, null);
            DB::connection('second')->table('cash_sessions')->where('id', $sessionA)->update(['status' => 'closed', 'closed_at' => now()]);
        });

        $movement = $cash->recordMovement($sessionA, CashMovementType::In, '500', null, $manager->id, null, null, 'race-key-0002');

        $this->assertSame(500, $movement->amount);
        $this->assertSame(1, DB::table('cash_movements')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_movement_with_the_same_key_but_other_data_committed_by_another_connection_is_a_duplicate_operation(): void
    {
        [$tenantId, $manager, $cash, , , $sessionA] = $this->twoOpenRegisters();
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('for update', function () use ($tenantId, $sessionA): void {
            $this->insertRacedKeyedMovement($tenantId, $sessionA, 'race-key-0003', 'in', 500, 'first');
        });

        try {
            $cash->recordMovement($sessionA, CashMovementType::In, '500', 'second', $manager->id, null, null, 'race-key-0003');
            $this->fail('Expected the different data to be rejected.');
        } catch (CashOperationRejected $exception) {
            $this->assertSame('duplicate_operation', $exception->reason);
        }

        $this->assertSame(1, DB::table('cash_movements')->where('tenant_id', $tenantId)->count());
        $this->assertSame(10000, (int) DB::table('cash_sessions')->where('id', $sessionA)->value('expected_cash'));
    }

    public function test_a_key_taken_by_another_connection_between_the_check_and_the_insert_is_reported_not_a_server_error(): void
    {
        [$tenantId, $manager, $cash, , $sessionB, $sessionA] = $this->twoOpenRegisters();
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('insert into `cash_movements`', function () use ($tenantId, $sessionB): void {
            $this->insertRacedKeyedMovement($tenantId, $sessionB, 'race-key-0004', 'in', 500, null);
        });

        try {
            $cash->recordMovement($sessionA, CashMovementType::In, '500', null, $manager->id, null, null, 'race-key-0004');
            $this->fail('Expected the key of another session to be rejected.');
        } catch (CashOperationRejected $exception) {
            $this->assertSame('duplicate_operation', $exception->reason);
        }

        $this->assertSame(1, DB::table('cash_movements')->where('tenant_id', $tenantId)->where('operation_key', 'race-key-0004')->count());
        $this->assertSame(10000, (int) DB::table('cash_sessions')->where('id', $sessionA)->value('expected_cash'));
    }

    public function test_a_key_taken_by_another_connection_between_the_check_and_the_insert_over_http_is_a_validation_error(): void
    {
        [$tenantId, $manager, , , $sessionB, $sessionA] = $this->twoOpenRegisters();
        $this->assertSnapshotIsolationOnBothConnections();

        $this->insertOnceBefore('insert into `cash_movements`', function () use ($tenantId, $sessionB): void {
            $this->insertRacedKeyedMovement($tenantId, $sessionB, 'race-key-0005', 'in', 500, null);
        });

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), ['session_id' => $sessionA, 'type' => 'in', 'amount' => '500', 'operation_key' => 'race-key-0005'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('operation_key');

        $this->assertSame(10000, (int) DB::table('cash_sessions')->where('id', $sessionA)->value('expected_cash'));
    }

    public function test_the_reference_uniqueness_migration_renames_existing_duplicates_and_keeps_the_oldest(): void
    {
        [$tenantId, , , , $sessionB, $sessionA] = $this->twoOpenRegisters();
        $migration = require database_path('../modules/Cash/database/migrations/2026_12_15_080000_add_reference_uniqueness_to_cash_movements.php');

        $migration->down();

        try {
            $first = $this->insertRawMovement($tenantId, $sessionA, 'sale', '#9', 100);
            $second = $this->insertRawMovement($tenantId, $sessionA, 'sale', '#9', 200);
            $third = $this->insertRawMovement($tenantId, $sessionB, 'sale', '#9', 300);
            $otherType = $this->insertRawMovement($tenantId, $sessionA, 'out', '#9', -50);
            $unrelated = $this->insertRawMovement($tenantId, $sessionA, 'in', null, 10);
            $alsoUnrelated = $this->insertRawMovement($tenantId, $sessionA, 'in', null, 20);

            $migration->up();

            $this->assertSame('#9', DB::table('cash_movements')->where('id', $first)->value('reference'));
            $this->assertSame('#9#dup'.$second, DB::table('cash_movements')->where('id', $second)->value('reference'));
            $this->assertSame('#9#dup'.$third, DB::table('cash_movements')->where('id', $third)->value('reference'));
            $this->assertSame('#9', DB::table('cash_movements')->where('id', $otherType)->value('reference'));
            $this->assertNull(DB::table('cash_movements')->where('id', $unrelated)->value('reference'));
            $this->assertNull(DB::table('cash_movements')->where('id', $alsoUnrelated)->value('reference'));
            $this->assertSame(10, (int) DB::table('cash_movements')->where('id', $unrelated)->value('amount'));
            $this->assertSame(6, DB::table('cash_movements')->where('tenant_id', $tenantId)->count());

            try {
                $this->insertRawMovement($tenantId, $sessionA, 'sale', '#9', 400);
                $this->fail('The unique index was not created.');
            } catch (UniqueConstraintViolationException) {
                $this->assertTrue($this->referenceIndexExists());
            }
        } finally {
            if (! $this->referenceIndexExists()) {
                $migration->up();
            }
        }
    }

    /**
     * @return array{0: int, 1: User, 2: CashBook, 3: int, 4: int, 5: int}
     */
    private function twoOpenRegisters(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantId, ['code' => 'LOC-A']);
        $locationB = $this->createLocation($tenantId, ['code' => 'LOC-B']);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);

        $cash = $this->app->make(CashBook::class);
        $sessionA = $cash->open($cash->createRegister($locationA, 'A', 'HUF', $manager->id)->id, '10000', $manager->id)->id;
        $sessionB = $cash->open($cash->createRegister($locationB, 'B', 'HUF', $manager->id)->id, '10000', $manager->id)->id;

        return [$tenantId, $manager, $cash, $locationA, $sessionB, $sessionA];
    }

    private function insertRawMovement(int $tenantId, int $sessionId, string $type, ?string $reference, int $amount): int
    {
        return (int) DB::table('cash_movements')->insertGetId([
            'tenant_id' => $tenantId,
            'session_id' => $sessionId,
            'type' => $type,
            'amount' => $amount,
            'reference' => $reference,
            'note' => 'legacy',
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function referenceIndexExists(): bool
    {
        return collect(Schema::getIndexes('cash_movements'))->contains(static fn (array $index): bool => $index['name'] === 'cash_movements_tenant_type_reference_unique');
    }

    private function insertRacedSale(int $tenantId, int $sessionId, string $reference, int $amount): void
    {
        DB::connection('second')->table('cash_movements')->insert([
            'tenant_id' => $tenantId,
            'session_id' => $sessionId,
            'type' => 'sale',
            'amount' => $amount,
            'reference' => $reference,
            'note' => 'raced',
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertRacedKeyedMovement(int $tenantId, int $sessionId, string $operationKey, string $type, int $amount, ?string $note): void
    {
        DB::connection('second')->table('cash_movements')->insert([
            'tenant_id' => $tenantId,
            'session_id' => $sessionId,
            'type' => $type,
            'amount' => $amount,
            'operation_key' => $operationKey,
            'note' => $note,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assertSnapshotIsolationOnBothConnections(): void
    {
        foreach ([DB::connection(), DB::connection('second')] as $connection) {
            $setting = $connection->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

            $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
            $this->assertSame(1, (int) $setting->enabled, 'The race tests must run with snapshot isolation enabled.');
        }
    }

    private function insertOnceBefore(string $fragment, callable $change): void
    {
        $done = false;

        DB::connection()->beforeExecuting(static function (string $sql) use (&$done, $fragment, $change): void {
            if ($done || ! str_contains(strtolower($sql), $fragment)) {
                return;
            }

            $done = true;
            $change();
        });
    }
}
