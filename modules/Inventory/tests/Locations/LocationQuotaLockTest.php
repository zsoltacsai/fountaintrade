<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Locations;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Inventory\Services\LocationQuota;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LocationQuotaLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_location_quota_serializes_creation_on_the_tenant_row_with_snapshot_isolation_enabled(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The tenant row lock needs a real MariaDB server.');
        }

        $default = (string) config('database.default');
        $manager = $this->app->make(DatabaseManager::class);

        foreach (['location_quota_main', 'location_quota_probe'] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$default)]);
        }

        $main = $manager->connection('location_quota_main');
        $probe = $manager->connection('location_quota_probe');

        foreach ([$main, $probe] as $connection) {
            $connection->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $setting = $connection->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

            $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
            $this->assertSame(1, (int) $setting->enabled, 'The lock test must run with snapshot isolation enabled.');
        }

        $tenantId = (int) $probe->table('tenants')->insertGetId([
            'name' => 'Location Lock Probe',
            'slug' => 'location-lock-probe-'.bin2hex(random_bytes(4)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $entitlements = $this->createStub(Entitlements::class);
        $entitlements->method('hasPlan')->willReturn(true);
        $entitlements->method('limit')->willReturn(1);
        $this->app->instance(Entitlements::class, $entitlements);

        $manager->setDefaultConnection('location_quota_main');

        try {
            $this->app->make(ManagesTenantContext::class)->set($tenantId);
            $quota = $this->app->make(LocationQuota::class);
            $written = 0;
            $create = static function () use (&$written): void {
                $written++;
            };

            $probe->beginTransaction();
            $probe->table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

            try {
                $quota->guard($create);
                $this->fail('The location quota did not wait for the tenant row lock.');
            } catch (DeadlockException|QueryException $exception) {
                $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
                $this->assertStringNotContainsString('Record has changed', $exception->getMessage());
            }

            $this->assertSame(0, $written);

            $probe->table('inventory_locations')->insert([
                'tenant_id' => $tenantId,
                'code' => 'WINNER',
                'name' => 'Winner',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $probe->commit();

            try {
                $quota->guard($create);
                $this->fail('The location quota ignored the location created by the other connection.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('code', $exception->errors());
            }

            $this->assertSame(0, $written);

            $probe->table('inventory_locations')->where('tenant_id', $tenantId)->delete();
            $quota->guard($create);

            $this->assertSame(1, $written);
        } finally {
            $manager->setDefaultConnection($default);

            if ($probe->transactionLevel() > 0) {
                $probe->rollBack();
            }

            $probe->table('inventory_locations')->where('tenant_id', $tenantId)->delete();
            $probe->table('tenants')->where('id', $tenantId)->delete();
            $manager->purge('location_quota_main');
            $manager->purge('location_quota_probe');
        }
    }

    public function test_a_workspace_without_a_plan_skips_the_gate_and_the_tenant_lock(): void
    {
        $entitlements = $this->createStub(Entitlements::class);
        $entitlements->method('hasPlan')->willReturn(false);
        $this->app->instance(Entitlements::class, $entitlements);

        $written = false;
        $this->app->make(LocationQuota::class)->guard(static function () use (&$written): void {
            $written = true;
        });

        $this->assertTrue($written);
    }
}
