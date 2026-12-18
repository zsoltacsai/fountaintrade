<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class NavIncomingPlanTest extends TestCase
{
    use RefreshDatabase;

    private const string MODULE = 'invoicing-nav-incoming';

    private const array WITH_MODULE = [PlanSlug::Business, PlanSlug::Premium, PlanSlug::Enterprise, PlanSlug::Friend];

    public function test_the_seeded_business_and_above_plans_carry_the_module_and_the_lower_plans_do_not(): void
    {
        foreach (PlanSlug::cases() as $slug) {
            $plan = Plan::query()->where('slug', $slug->value)->firstOrFail();

            $this->assertSame(in_array($slug, self::WITH_MODULE, true), in_array(self::MODULE, $plan->default_modules, true), $slug->value);
        }
    }

    public function test_the_migration_gives_installed_plan_rows_the_module_idempotently_and_a_tenant_passes_only_with_it(): void
    {
        foreach (self::WITH_MODULE as $slug) {
            $plan = Plan::query()->where('slug', $slug->value)->firstOrFail();
            $plan->default_modules = array_values(array_diff($plan->default_modules, [self::MODULE]));
            $plan->save();
        }

        $entitlements = $this->app->make(Entitlements::class);
        $business = Tenant::create(['name' => 'Installed Business']);
        $starter = Tenant::create(['name' => 'Installed Starter']);
        $entitlements->assignPlanForTenant($business->id, PlanSlug::Business);
        $entitlements->assignPlanForTenant($starter->id, PlanSlug::Starter);
        $this->flushEntitlementCaches();

        $this->app->make(ManagesTenantContext::class)->runAs($business->id, fn () => $this->assertFalse($this->app->make(Entitlements::class)->hasModule(self::MODULE)));

        $migration = require database_path('../modules/Core/database/migrations/2027_01_08_110000_add_invoicing_nav_incoming_to_core_plans.php');
        $migration->up();
        $snapshot = DB::table('core_plans')->orderBy('id')->get()->all();
        $migration->up();
        $this->flushEntitlementCaches();

        $this->assertEquals($snapshot, DB::table('core_plans')->orderBy('id')->get()->all());

        foreach (self::WITH_MODULE as $slug) {
            $modules = Plan::query()->where('slug', $slug->value)->firstOrFail()->default_modules;
            $this->assertSame(1, count(array_keys($modules, self::MODULE, true)), $slug->value);
        }

        foreach ([PlanSlug::Starter, PlanSlug::Start] as $slug) {
            $this->assertNotContains(self::MODULE, Plan::query()->where('slug', $slug->value)->firstOrFail()->default_modules);
        }

        $context = $this->app->make(ManagesTenantContext::class);
        $context->runAs($business->id, fn () => $this->assertTrue($this->app->make(Entitlements::class)->hasModule(self::MODULE)));
        $context->runAs($starter->id, fn () => $this->assertFalse($this->app->make(Entitlements::class)->hasModule(self::MODULE)));
    }

    private function flushEntitlementCaches(): void
    {
        Cache::flush();
        $this->app->forgetScopedInstances();
    }
}
