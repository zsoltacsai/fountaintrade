<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Lifecycle\NavPendingCredentialPurger;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class NavPendingCredentialLifecycleTest extends TestCase
{
    use PreparesNavKeys;
    use RefreshDatabase;

    public function test_the_purger_is_tagged_and_removes_only_the_given_tenants_pending_credentials(): void
    {
        [$tenantA, $ownerA] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->unreachable = true;
        $this->manager()->submit($ownerA, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        [$tenantB, $ownerB] = $this->navTenant();
        $this->switchTenant($tenantB);
        $this->manager()->submit($ownerB, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $tagged = collect($this->app->tagged(TenantDataPurger::TAG))->filter(static fn (TenantDataPurger $purger): bool => $purger instanceof NavPendingCredentialPurger);
        $this->assertCount(1, $tagged);
        $this->assertSame('invoicing-hu', $tagged->first()->module());

        $this->assertSame(1, $this->app->make(NavPendingCredentialPurger::class)->purge($tenantA));

        $this->assertSame(0, DB::table('invoicing_hu_nav_pending_credentials')->where('tenant_id', $tenantA)->count());
        $this->assertSame(1, DB::table('invoicing_hu_nav_pending_credentials')->where('tenant_id', $tenantB)->count());
    }

    public function test_the_down_migration_is_empty_and_keeps_the_pending_credentials(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav()->unreachable = true;
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $migration = require dirname(__DIR__).'/database/migrations/2026_12_16_100000_create_invoicing_hu_nav_pending_credentials_table.php';

        $migration->down();

        $this->assertTrue(Schema::hasTable('invoicing_hu_nav_pending_credentials'));
        $this->assertSame(1, DB::table('invoicing_hu_nav_pending_credentials')->count());
    }

    public function test_one_pending_row_exists_per_tenant_and_environment(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav()->unreachable = true;

        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(['login' => 'second']), 'password', null, null);

        $this->assertSame(1, DB::table('invoicing_hu_nav_pending_credentials')->count());
        $this->assertSame(2, (int) DB::table('invoicing_hu_nav_pending_credentials')->value('revision'));
    }
}
