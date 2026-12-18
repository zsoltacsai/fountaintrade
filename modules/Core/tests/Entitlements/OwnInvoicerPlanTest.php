<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Database\Seeders\PlanSeeder;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnInvoicerPlanTest extends TestCase
{
    use RefreshDatabase;

    private const array MODULES = ['invoicing-own', 'invoicing-hu', 'invoicing-us', 'invoicing-uk'];

    private const array QUOTAS = [
        'starter' => 50,
        'start' => 50,
        'business' => 100,
        'premium' => 500,
        'enterprise' => null,
        'friend' => null,
    ];

    public function test_every_standard_plan_carries_the_own_invoicer_modules_and_the_agreed_monthly_quotas(): void
    {
        foreach (PlanSlug::cases() as $slug) {
            $plan = Plan::query()->where('slug', $slug->value)->firstOrFail();

            foreach (self::MODULES as $module) {
                $this->assertSame(1, count(array_keys($plan->default_modules, $module, true)), $slug->value.' '.$module);
            }

            $this->assertSame(self::QUOTAS[$slug->value], $plan->default_limits['own_invoices_per_month'], $slug->value);
            $this->assertSame(self::QUOTAS[$slug->value], $plan->default_limits['invoice_emails_per_month'], $slug->value);
        }
    }

    public function test_the_seeder_is_idempotent_and_does_not_overwrite_an_edited_plan_row(): void
    {
        $business = Plan::query()->where('slug', 'business')->firstOrFail();
        $business->default_limits = [...$business->default_limits, 'own_invoices_per_month' => 250];
        $business->save();
        $before = Plan::query()->count();

        $this->app->make(PlanSeeder::class)->run();
        $this->app->make(PlanSeeder::class)->run();

        $this->assertSame($before, Plan::query()->count());

        $business = Plan::query()->where('slug', 'business')->firstOrFail();
        $this->assertSame(250, $business->default_limits['own_invoices_per_month']);
        $this->assertSame(1, count(array_keys($business->default_modules, 'invoicing-own', true)));
        $this->assertSame(
            count($business->default_modules),
            count(array_unique($business->default_modules)),
        );
    }

    public function test_the_seeded_plan_definitions_include_the_own_invoicer_modules_and_quotas(): void
    {
        foreach (PlanSeeder::plans() as $plan) {
            foreach (self::MODULES as $module) {
                $this->assertContains($module, $plan['default_modules'], $plan['slug']);
            }

            $this->assertSame(self::QUOTAS[$plan['slug']], $plan['default_limits']['own_invoices_per_month'], $plan['slug']);
            $this->assertSame(self::QUOTAS[$plan['slug']], $plan['default_limits']['invoice_emails_per_month'], $plan['slug']);
        }
    }

    public function test_a_tenant_receives_the_modules_and_its_quota_through_its_plan_and_tenants_stay_isolated(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $starter = Tenant::create(['name' => 'Starter Shop']);
        $business = Tenant::create(['name' => 'Business Shop']);
        $otherBusiness = Tenant::create(['name' => 'Other Business Shop']);
        $premium = Tenant::create(['name' => 'Premium Shop']);
        $enterprise = Tenant::create(['name' => 'Enterprise Shop']);
        $planless = Tenant::create(['name' => 'Planless Shop']);

        $entitlements->assignPlanForTenant($starter->id, PlanSlug::Starter);
        $entitlements->assignPlanForTenant($business->id, PlanSlug::Business);
        $entitlements->assignPlanForTenant($otherBusiness->id, PlanSlug::Business);
        $entitlements->assignPlanForTenant($premium->id, PlanSlug::Premium);
        $entitlements->assignPlanForTenant($enterprise->id, PlanSlug::Enterprise);

        $entitlements->setLimitOverrideForTenant($business->id, 'own_invoices_per_month', 1000);
        $entitlements->disableModuleForTenant($business->id, 'invoicing-us');

        foreach ([[$starter, 50], [$otherBusiness, 100], [$premium, 500], [$enterprise, null]] as [$tenant, $quota]) {
            $context->runAs($tenant->id, function () use ($entitlements, $quota): void {
                foreach (self::MODULES as $module) {
                    $this->assertTrue($entitlements->hasModule($module), $module);
                }

                $this->assertSame($quota, $entitlements->limit('own_invoices_per_month'));
                $this->assertSame($quota, $entitlements->limit('invoice_emails_per_month'));
            });
        }

        $context->runAs($business->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('invoicing-own'));
            $this->assertTrue($entitlements->hasModule('invoicing-hu'));
            $this->assertFalse($entitlements->hasModule('invoicing-us'));
            $this->assertSame(1000, $entitlements->limit('own_invoices_per_month'));
            $this->assertSame(100, $entitlements->limit('invoice_emails_per_month'));
        });

        $context->runAs($planless->id, function () use ($entitlements): void {
            $this->assertFalse($entitlements->hasPlan());
            $this->assertFalse($entitlements->hasModule('invoicing-own'));
            $this->assertSame(0, $entitlements->limit('own_invoices_per_month'));
        });
    }

    public function test_the_migration_backfills_installed_plan_rows_without_touching_custom_plans_or_tenant_entitlements(): void
    {
        $custom = Plan::query()->create([
            'slug' => 'comped-agency',
            'name_hu' => 'Egyedi',
            'name_en' => 'Custom',
            'description_hu' => 'Egyedi csomag.',
            'description_en' => 'Custom plan.',
            'is_public' => false,
            'sort_order' => 20,
            'prices' => ['HUF' => 0],
            'default_limits' => ['users' => 5],
            'default_modules' => ['core', 'pos'],
            'default_features' => [],
            'included_addons' => [],
        ]);

        $entitlements = $this->app->make(Entitlements::class);
        $business = Tenant::create(['name' => 'Installed Business']);
        $comped = Tenant::create(['name' => 'Comped Agency']);
        $entitlements->assignPlanForTenant($business->id, PlanSlug::Business);
        $entitlements->assignPlanForTenant($comped->id, 'comped-agency');
        $entitlements->setLimitOverrideForTenant($business->id, 'own_invoices_per_month', 1000);
        $entitlements->disableModuleForTenant($business->id, 'invoicing-us');

        $stripLimits = ['own_invoices_per_month', 'invoice_emails_per_month'];

        foreach (PlanSlug::cases() as $slug) {
            $plan = Plan::query()->where('slug', $slug->value)->firstOrFail();
            $limits = array_diff_key($plan->default_limits, array_flip($stripLimits));
            $plan->default_modules = array_values(array_diff($plan->default_modules, self::MODULES));

            if ($slug === PlanSlug::Business) {
                $limits['own_invoices_per_month'] = 250;
            }

            if ($slug === PlanSlug::Premium) {
                $limits['invoice_emails_per_month'] = null;
            }

            $plan->default_limits = $limits;
            $plan->save();
        }

        $tenantRowsBefore = DB::table('core_tenant_entitlements')->orderBy('id')->get()->all();
        $customBefore = DB::table('core_plans')->where('id', $custom->id)->first();
        $this->flushEntitlementCaches();

        $migration = require database_path('../modules/Core/database/migrations/2027_01_02_100000_add_own_invoicer_to_core_plans.php');
        $migration->up();
        $ukMigration = require database_path('../modules/Core/database/migrations/2027_01_08_100000_add_invoicing_uk_to_core_plans.php');
        $ukMigration->up();
        $snapshot = DB::table('core_plans')->orderBy('id')->get()->all();
        $migration->up();
        $ukMigration->up();
        $this->flushEntitlementCaches();

        $this->assertEquals($snapshot, DB::table('core_plans')->orderBy('id')->get()->all());

        foreach (PlanSlug::cases() as $slug) {
            $plan = Plan::query()->where('slug', $slug->value)->firstOrFail();

            foreach (self::MODULES as $module) {
                $this->assertSame(1, count(array_keys($plan->default_modules, $module, true)), $slug->value.' '.$module);
            }

            $this->assertContains('pos', $plan->default_modules);
            $this->assertSame(
                match ($slug) {
                    PlanSlug::Business => 250,
                    default => self::QUOTAS[$slug->value],
                },
                $plan->default_limits['own_invoices_per_month'],
                $slug->value,
            );
            $this->assertSame(
                match ($slug) {
                    PlanSlug::Premium => null,
                    default => self::QUOTAS[$slug->value],
                },
                $plan->default_limits['invoice_emails_per_month'],
                $slug->value,
            );
            $this->assertSame(4, count(array_intersect($plan->default_modules, self::MODULES)));
        }

        $this->assertEquals($customBefore, DB::table('core_plans')->where('id', $custom->id)->first());
        $this->assertEquals($tenantRowsBefore, DB::table('core_tenant_entitlements')->orderBy('id')->get()->all());

        $context = $this->app->make(ManagesTenantContext::class);
        $entitlements = $this->app->make(Entitlements::class);

        $context->runAs($business->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('invoicing-own'));
            $this->assertFalse($entitlements->hasModule('invoicing-us'));
            $this->assertSame(1000, $entitlements->limit('own_invoices_per_month'));
            $this->assertSame(100, $entitlements->limit('invoice_emails_per_month'));
        });

        $context->runAs($comped->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('pos'));
            $this->assertFalse($entitlements->hasModule('invoicing-own'));
            $this->assertSame(0, $entitlements->limit('own_invoices_per_month'));
        });
    }

    public function test_the_migration_down_changes_nothing_and_a_missing_or_unreadable_plan_row_is_skipped(): void
    {
        Plan::query()->where('slug', 'friend')->delete();
        DB::table('core_plans')->where('slug', 'start')->update(['default_modules' => '"unreadable"']);
        $before = DB::table('core_plans')->orderBy('id')->get()->all();

        $migration = require database_path('../modules/Core/database/migrations/2027_01_02_100000_add_own_invoicer_to_core_plans.php');
        $migration->up();
        $afterUp = DB::table('core_plans')->orderBy('id')->get()->all();
        $migration->down();

        $this->assertEquals($afterUp, DB::table('core_plans')->orderBy('id')->get()->all());
        $this->assertEquals(
            collect($before)->firstWhere('slug', 'start'),
            collect($afterUp)->firstWhere('slug', 'start'),
        );
        $this->assertNull(Plan::query()->where('slug', 'friend')->first());
    }

    public function test_the_united_kingdom_migration_adds_only_that_module_to_standard_plan_rows(): void
    {
        $custom = Plan::query()->create([
            'slug' => 'comped-agency',
            'name_hu' => 'Egyedi',
            'name_en' => 'Custom',
            'description_hu' => 'Egyedi csomag.',
            'description_en' => 'Custom plan.',
            'is_public' => false,
            'sort_order' => 20,
            'prices' => ['HUF' => 0],
            'default_limits' => ['users' => 5],
            'default_modules' => ['core', 'pos'],
            'default_features' => [],
            'included_addons' => [],
        ]);

        foreach (PlanSlug::cases() as $slug) {
            $plan = Plan::query()->where('slug', $slug->value)->firstOrFail();
            $plan->default_modules = array_values(array_diff($plan->default_modules, ['invoicing-uk']));
            $plan->save();
        }

        $customBefore = DB::table('core_plans')->where('id', $custom->id)->first();
        $migration = require database_path('../modules/Core/database/migrations/2027_01_08_100000_add_invoicing_uk_to_core_plans.php');
        $migration->up();
        $migration->up();
        $migration->down();

        foreach (PlanSlug::cases() as $slug) {
            $plan = Plan::query()->where('slug', $slug->value)->firstOrFail();
            $this->assertSame(1, count(array_keys($plan->default_modules, 'invoicing-uk', true)), $slug->value);
            $this->assertContains('invoicing-own', $plan->default_modules);
        }

        $this->assertEquals($customBefore, DB::table('core_plans')->where('id', $custom->id)->first());
    }

    private function flushEntitlementCaches(): void
    {
        Cache::flush();
        $this->app->forgetScopedInstances();
    }
}
