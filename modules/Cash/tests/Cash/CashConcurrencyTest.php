<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use App\Models\User;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CashConcurrencyTest extends TestCase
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
