<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Closings\ClosedDayGuard;
use FountainTrade\Pos\Closings\ClosingLock;
use FountainTrade\Pos\Closings\DailyClosingService;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ClosingRaceTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private const string SALE = 'closing_race_sale';

    private const string CLOSING = 'closing_race_closing';

    private ConnectionInterface $sale;

    private ConnectionInterface $closing;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The closing lock needs a real MariaDB server.');
        }

        $default = (string) config('database.default');
        $manager = $this->app->make(DatabaseManager::class);

        foreach ([self::SALE, self::CLOSING] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$default)]);
        }

        $this->sale = $manager->connection(self::SALE);
        $this->closing = $manager->connection(self::CLOSING);

        foreach ([$this->sale, $this->closing] as $connection) {
            $connection->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $setting = $connection->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

            $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
            $this->assertSame(1, (int) $setting->enabled, 'The race tests must run with snapshot isolation enabled.');
        }

        $this->tenantId = (int) $this->sale->table('tenants')->insertGetId([
            'name' => 'Closing Race Probe',
            'slug' => 'closing-race-probe-'.bin2hex(random_bytes(4)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actAsTenant($this->tenantId);
    }

    protected function tearDown(): void
    {
        $manager = $this->app->make(DatabaseManager::class);

        foreach ([self::SALE, self::CLOSING] as $name) {
            $connection = $manager->connection($name);

            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        }

        if (isset($this->sale, $this->tenantId)) {
            $this->sale->table('pos_daily_closings')->where('tenant_id', $this->tenantId)->delete();
            $this->sale->table('tenants')->where('id', $this->tenantId)->delete();
        }

        $manager->purge(self::SALE);
        $manager->purge(self::CLOSING);

        parent::tearDown();
    }

    public function test_a_closing_waits_for_a_sale_that_is_still_in_flight(): void
    {
        $lock = $this->app->make(ClosingLock::class);

        $this->sale->beginTransaction();
        $lock->shared(self::SALE);

        $this->closing->beginTransaction();

        try {
            $lock->exclusive(self::CLOSING);
            $this->fail('The closing did not wait for the sale holding the share lock.');
        } catch (DeadlockException|QueryException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
        }

        $this->closing->rollBack();
        $this->sale->commit();

        $this->closing->beginTransaction();
        $lock->exclusive(self::CLOSING);
        $this->closing->commit();
        $this->addToAssertionCount(1);
    }

    public function test_a_sale_waits_for_a_closing_in_progress_and_then_sees_it(): void
    {
        $lock = $this->app->make(ClosingLock::class);
        $guard = $this->app->make(ClosedDayGuard::class);
        $at = CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC');

        $this->closing->beginTransaction();
        $lock->exclusive(self::CLOSING);
        $this->insertClosing($this->closing, '2026-12-10');

        $this->sale->beginTransaction();

        try {
            $lock->shared(self::SALE);
            $this->fail('The sale did not wait for the closing holding the exclusive lock.');
        } catch (DeadlockException|QueryException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
        }

        $this->sale->rollBack();
        $this->closing->commit();

        $this->sale->beginTransaction();
        $lock->shared(self::SALE);

        $this->assertTrue($guard->isClosedUnderLock(1, $at, self::SALE));

        $this->sale->commit();
    }

    public function test_a_sale_whose_snapshot_predates_the_closing_is_still_rejected(): void
    {
        $lock = $this->app->make(ClosingLock::class);
        $guard = $this->app->make(ClosedDayGuard::class);
        $at = CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC');

        $this->sale->beginTransaction();
        $this->assertSame(0, $this->sale->table('pos_daily_closings')->where('tenant_id', $this->tenantId)->count());

        $this->closing->beginTransaction();
        $lock->exclusive(self::CLOSING);
        $this->insertClosing($this->closing, '2026-12-10');
        $this->closing->commit();

        $this->assertSame(0, $this->sale->table('pos_daily_closings')->where('tenant_id', $this->tenantId)->count(), 'The sale transaction must still hold its older snapshot.');

        $lock->shared(self::SALE);

        $this->assertTrue($guard->isClosedUnderLock(1, $at, self::SALE));

        $this->sale->rollBack();
    }

    public function test_a_day_without_a_closing_stays_open_under_the_lock(): void
    {
        $lock = $this->app->make(ClosingLock::class);
        $guard = $this->app->make(ClosedDayGuard::class);

        $this->sale->beginTransaction();
        $lock->shared(self::SALE);

        $this->assertFalse($guard->isClosedUnderLock(1, CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'), self::SALE));

        $this->sale->commit();
    }

    private function insertClosing(ConnectionInterface $connection, string $date): void
    {
        $connection->table('pos_daily_closings')->insert([
            'tenant_id' => $this->tenantId,
            'closing_date' => $date,
            'location_id' => null,
            'scope_key' => DailyClosingService::scopeKey(null),
            'currency_code' => 'HUF',
            'sales_count' => 0,
            'returns_count' => 0,
            'sales_net_total' => 0,
            'sales_vat_total' => 0,
            'sales_gross_total' => 0,
            'returns_net_total' => 0,
            'returns_vat_total' => 0,
            'returns_gross_total' => 0,
            'net_total' => 0,
            'vat_total' => 0,
            'gross_total' => 0,
            'vat_breakdown' => '[]',
            'payment_breakdown' => '[]',
            'cash_summary' => '[]',
            'closed_at' => '2026-12-11 00:10:00',
            'created_at' => '2026-12-11 00:10:00',
            'updated_at' => '2026-12-11 00:10:00',
        ]);
    }
}
