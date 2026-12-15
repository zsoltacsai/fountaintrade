<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Pos\Sales\SaleKeyConflict;
use FountainTrade\Pos\Sales\SaleSubmissionLedger;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SaleSubmissionLedgerConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_connections_with_snapshot_isolation_record_exactly_one_sale_for_one_key(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The idempotency lock needs a real MariaDB server.');
        }

        $default = (string) config('database.default');
        $manager = $this->app->make(DatabaseManager::class);

        foreach (['sale_ledger_a', 'sale_ledger_b'] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$default)]);
        }

        $first = $manager->connection('sale_ledger_a');
        $second = $manager->connection('sale_ledger_b');

        foreach ([$first, $second] as $connection) {
            $connection->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $setting = $connection->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

            $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
            $this->assertSame(1, (int) $setting->enabled, 'The idempotency test must run with snapshot isolation enabled.');
        }

        $tenantId = (int) $first->table('tenants')->insertGetId([
            'name' => 'Idempotency Probe',
            'slug' => 'idempotency-probe-'.bin2hex(random_bytes(4)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = $this->createStub(TenantContext::class);
        $context->method('currentTenantId')->willReturn((string) $tenantId);
        $ledger = new SaleSubmissionLedger($manager, $context);

        $key = (string) Str::uuid();
        $hash = hash('sha256', 'cart');
        $recorded = [];
        $record = static function (string $who, int $saleId) use (&$recorded): callable {
            return static function () use ($who, $saleId, &$recorded): int {
                $recorded[] = $who;

                return $saleId;
            };
        };

        try {
            $result = $ledger->run($key, $hash, function () use ($ledger, $key, $hash, $record, &$recorded): int {
                try {
                    $ledger->run($key, $hash, $record('second', 222), 'sale_ledger_b');
                    $this->fail('The second connection did not wait for the key held by the first one.');
                } catch (DeadlockException|QueryException $exception) {
                    $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
                    $this->assertStringNotContainsString('Record has changed', $exception->getMessage());
                }

                $this->assertSame([], $recorded);

                return ($record('first', 111))();
            }, 'sale_ledger_a');

            $this->assertSame(['sale_id' => 111, 'replayed' => false], $result);

            $replay = $ledger->run($key, $hash, $record('second', 222), 'sale_ledger_b');

            $this->assertSame(['sale_id' => 111, 'replayed' => true], $replay);
            $this->assertSame(['first'], $recorded);

            try {
                $ledger->run($key, hash('sha256', 'other cart'), $record('second', 222), 'sale_ledger_b');
                $this->fail('A different request replayed the key.');
            } catch (SaleKeyConflict) {
                $this->assertSame(['first'], $recorded);
            }

            $this->assertSame(1, $first->table(SaleSubmissionLedger::TABLE)->where('tenant_id', $tenantId)->count());
        } finally {
            foreach ([$first, $second] as $connection) {
                if ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            }

            $first->table(SaleSubmissionLedger::TABLE)->where('tenant_id', $tenantId)->delete();
            $first->table('tenants')->where('id', $tenantId)->delete();
            $manager->purge('sale_ledger_a');
            $manager->purge('sale_ledger_b');
        }
    }

    public function test_a_failing_sale_rolls_the_key_back_with_it(): void
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Rollback Probe',
            'slug' => 'rollback-probe-'.bin2hex(random_bytes(4)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = $this->createStub(TenantContext::class);
        $context->method('currentTenantId')->willReturn((string) $tenantId);
        $ledger = new SaleSubmissionLedger($this->app->make(DatabaseManager::class), $context);
        $key = (string) Str::uuid();

        try {
            $ledger->run($key, hash('sha256', 'cart'), static function (): int {
                throw new \RuntimeException('sale failed');
            });
            $this->fail('The failure was swallowed.');
        } catch (\RuntimeException) {
            $this->assertSame(0, DB::table(SaleSubmissionLedger::TABLE)->where('tenant_id', $tenantId)->count());
        }

        $this->assertSame(['sale_id' => 5, 'replayed' => false], $ledger->run($key, hash('sha256', 'cart'), static fn (): int => 5));
    }
}
