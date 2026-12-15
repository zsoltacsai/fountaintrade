<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use Closure;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Entitlements\QuotaGate;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Entitlements\TenantQuotaGate;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class QuotaGateTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'Quota Store']);
        $this->app->make(ManagesTenantContext::class)->set($this->tenant->id);
    }

    public function test_the_write_runs_while_the_projected_count_is_within_the_limit(): void
    {
        $this->limit(2);

        $result = $this->gate()->within('products', static fn (): int => 1, static fn (): string => 'written');

        $this->assertSame('written', $result);
    }

    public function test_the_write_is_skipped_when_the_projected_count_exceeds_the_limit(): void
    {
        $this->limit(2);
        $written = false;

        try {
            $this->gate()->within('products', static fn (): int => 2, static function () use (&$written): void {
                $written = true;
            });
            $this->fail('The limit was not enforced.');
        } catch (LimitExceeded $exceeded) {
            $this->assertSame(2, $exceeded->limit);
            $this->assertSame(3, $exceeded->currentCount);
        }

        $this->assertFalse($written);
    }

    public function test_a_bulk_write_counts_every_added_row(): void
    {
        $this->limit(5);

        $this->expectException(LimitExceeded::class);

        $this->gate()->within('products', static fn (): int => 3, static fn (): null => null, adding: 3);
    }

    public function test_a_workspace_without_a_plan_has_no_quota_at_all(): void
    {
        $this->assertFalse($this->app->make(Entitlements::class)->hasPlan());

        $this->expectException(LimitExceeded::class);

        $this->gate()->within('products', static fn (): int => 0, static fn (): null => null);
    }

    public function test_an_unlimited_limit_always_passes(): void
    {
        $this->limit(null);

        $this->assertSame('ok', $this->gate()->within('products', static fn (): int => 10_000, static fn (): string => 'ok'));
    }

    public function test_the_tenant_row_is_locked_before_the_count_and_the_write(): void
    {
        $this->limit(5);
        $sequence = [];

        DB::listen(static function (QueryExecuted $query) use (&$sequence): void {
            $sequence[] = strtolower($query->sql);
        });

        $this->gate()->within(
            'products',
            static function () use (&$sequence): int {
                $sequence[] = 'count';

                return 0;
            },
            static function () use (&$sequence): void {
                $sequence[] = 'write';
            },
        );

        $lock = null;

        foreach ($sequence as $index => $entry) {
            if (str_contains($entry, 'from `tenants`') && str_contains($entry, 'for update')) {
                $lock = $index;
                break;
            }
        }

        $this->assertNotNull($lock);
        $this->assertLessThan(array_search('count', $sequence, true), $lock);
        $this->assertLessThan(array_search('write', $sequence, true), array_search('count', $sequence, true));
    }

    public function test_it_refuses_to_run_without_a_tenant_context(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $this->gate()->within('products', static fn (): int => 0, static fn (): null => null);
    }

    public function test_two_connections_with_snapshot_isolation_serialize_on_the_tenant_row_without_a_record_changed_error(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The tenant row lock needs a real MariaDB server.');
        }

        $default = (string) config('database.default');
        $manager = $this->app->make(DatabaseManager::class);

        foreach (['quota_gate_a', 'quota_gate_b'] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$default)]);
        }

        $first = $manager->connection('quota_gate_a');
        $second = $manager->connection('quota_gate_b');

        foreach ([$first, $second] as $connection) {
            $connection->statement('SET SESSION innodb_lock_wait_timeout = 1');
        }

        foreach ([$first, $second] as $connection) {
            $setting = $connection->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

            $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
            $this->assertSame(1, (int) $setting->enabled, 'The lock test must run with snapshot isolation enabled.');
        }

        $tenantId = (int) $first->table('tenants')->insertGetId([
            'name' => 'Lock Probe',
            'slug' => 'lock-probe-'.bin2hex(random_bytes(4)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $entitlements = $this->createStub(Entitlements::class);
        $entitlements->method('limit')->willReturn(1);
        $context = $this->createStub(TenantContext::class);
        $context->method('currentTenantId')->willReturn((string) $tenantId);

        $gateOn = fn (Connection $connection): QuotaGate => new TenantQuotaGate(
            new class($this->app, $this->app->make(ConnectionFactory::class), $connection) extends DatabaseManager
            {
                public function __construct(Application $app, ConnectionFactory $factory, private readonly Connection $connection)
                {
                    parent::__construct($app, $factory);
                }

                /**
                 * @param  array<int, mixed>  $parameters
                 */
                public function __call($method, $parameters): mixed
                {
                    return $this->connection->{$method}(...$parameters);
                }
            },
            $context,
            $entitlements,
        );
        $count = static fn (Connection $connection): Closure => static fn (): int => $connection->table('core_audit_logs')->where('tenant_id', $tenantId)->count();
        $write = static fn (Connection $connection): Closure => static function () use ($connection, $tenantId): void {
            $connection->table('core_audit_logs')->insert(['tenant_id' => $tenantId, 'action' => 'quota.probe', 'occurred_at' => now()]);
        };

        try {
            $first->beginTransaction();
            $first->table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

            try {
                $gateOn($second)->within('products', $count($second), $write($second));
                $this->fail('The gate did not wait for the tenant row lock held by the other connection.');
            } catch (DeadlockException|QueryException $exception) {
                $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
                $this->assertStringNotContainsString('Record has changed', $exception->getMessage());
            }

            $first->table('core_audit_logs')->insert(['tenant_id' => $tenantId, 'action' => 'quota.probe', 'occurred_at' => now()]);
            $first->commit();

            try {
                $gateOn($second)->within('products', $count($second), $write($second));
                $this->fail('The gate ignored the row written by the other connection and let the limit be exceeded.');
            } catch (LimitExceeded $exceeded) {
                $this->assertSame(1, $exceeded->limit);
                $this->assertSame(2, $exceeded->currentCount);
            }

            $this->assertSame(1, $second->table('core_audit_logs')->where('tenant_id', $tenantId)->count());

            $gateOn($first)->within('products', static fn (): int => 0, function () use ($first, $second, $gateOn, $count, $write, $tenantId): void {
                try {
                    $gateOn($second)->within('products', $count($second), $write($second));
                    $this->fail('The second connection entered the gate while the first one held the tenant lock.');
                } catch (DeadlockException|QueryException $exception) {
                    $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
                }

                $this->assertSame(1, $first->table('core_audit_logs')->where('tenant_id', $tenantId)->count());
            });
        } finally {
            foreach ([$first, $second] as $connection) {
                if ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            }

            $first->table('core_audit_logs')->where('tenant_id', $tenantId)->delete();
            $first->table('tenants')->where('id', $tenantId)->delete();
            $manager->purge('quota_gate_a');
            $manager->purge('quota_gate_b');
        }
    }

    private function limit(?int $limit): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->assignPlanForTenant($this->tenant->id, 'start');
        $entitlements->setLimitOverrideForTenant($this->tenant->id, 'products', $limit);
    }

    private function gate(): QuotaGate
    {
        return $this->app->make(QuotaGate::class);
    }
}
