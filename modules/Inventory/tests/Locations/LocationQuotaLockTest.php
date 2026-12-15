<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Locations;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Services\LocationQuota;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LocationQuotaLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_location_quota_waits_for_the_tenant_row_lock_held_by_another_connection(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The tenant row lock needs a real MariaDB server.');
        }

        $default = (string) config('database.default');
        config(['database.connections.lock_probe' => config('database.connections.'.$default)]);
        $probe = $this->app->make(DatabaseManager::class)->connection('lock_probe');
        assert($probe instanceof Connection);

        $tenantId = (int) $probe->table('tenants')->insertGetId([
            'name' => 'Location Lock Probe',
            'slug' => 'location-lock-probe-'.bin2hex(random_bytes(4)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'premium');
            $this->app->make(ManagesTenantContext::class)->set($tenantId);
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

            $probe->beginTransaction();
            $probe->table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

            $written = false;

            try {
                $this->app->make(LocationQuota::class)->guard(static function () use (&$written): void {
                    $written = true;
                });
                $this->fail('The location quota did not wait for the tenant row lock.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
            }

            $this->assertFalse($written);
            $this->assertSame(0, Location::query()->count());

            $probe->commit();
        } finally {
            if ($probe->transactionLevel() > 0) {
                $probe->rollBack();
            }

            DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->delete();
            $probe->table('tenants')->where('id', $tenantId)->delete();
            $this->app->make(DatabaseManager::class)->purge('lock_probe');
        }
    }
}
