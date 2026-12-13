<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\AddonNotEligible;
use FountainTrade\Core\Contracts\Entitlements\AddonSlug;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Database\Seeders\PlanSeeder;
use FountainTrade\Core\Events\PlanChanged;
use FountainTrade\Core\Models\Addon;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PlanAndAddonTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_container_resolves_the_entitlement_contracts(): void
    {
        $this->assertInstanceOf(PlanRepository::class, $this->app->make(PlanRepository::class));
        $this->assertInstanceOf(Entitlements::class, $this->app->make(Entitlements::class));
        $this->assertContains('ft:plans:seed', config('deploy.expand_commands'));
    }

    public function test_seeder_populates_four_plans_and_two_addons_idempotently_with_exact_money_prices(): void
    {
        Plan::query()->delete();
        Addon::query()->delete();

        $this->assertSame(0, Artisan::call('ft:plans:seed'));
        $this->app->make(PlanSeeder::class)->run();

        $plans = $this->app->make(PlanRepository::class);
        $all = $plans->all();
        $public = $plans->public();

        $this->assertCount(6, $all);
        $this->assertCount(3, $public);
        $this->assertSame(['starter', 'business', 'premium', 'enterprise', 'friend', 'start'], array_map(static fn ($plan): string => $plan->slug, $all));
        $this->assertSame(['starter', 'business', 'premium'], array_map(static fn ($plan): string => $plan->slug, $public));
        $this->assertCount(7, $plans->allAddons());

        $start = $plans->get(PlanSlug::Start);
        $this->assertFalse($start->isPublic);
        $this->assertTrue($start->priceFor('HUF')->equals(Money::ofMinor(3990, 'HUF')));
        $this->assertTrue($start->priceFor('EUR')->equals(Money::ofMinor(1090, 'EUR')));
        $this->assertTrue($start->priceFor('GBP')->equals(Money::ofMinor(990, 'GBP')));
        $this->assertTrue($start->priceFor('USD')->equals(Money::ofMinor(1190, 'USD')));

        $starter = $plans->get(PlanSlug::Starter);
        $this->assertTrue($starter->priceFor('HUF')->equals(Money::ofMinor(5990, 'HUF')));
        $this->assertTrue($starter->priceFor('EUR')->equals(Money::ofMinor(1690, 'EUR')));
        $this->assertTrue($starter->priceFor('GBP')->equals(Money::ofMinor(1390, 'GBP')));
        $this->assertTrue($starter->priceFor('USD')->equals(Money::ofMinor(1790, 'USD')));

        $business = $plans->get(PlanSlug::Business);
        $this->assertTrue($business->priceFor('HUF')->equals(Money::ofMinor(12990, 'HUF')));
        $this->assertTrue($business->priceFor('EUR')->equals(Money::ofMinor(3490, 'EUR')));
        $this->assertTrue($business->priceFor('GBP')->equals(Money::ofMinor(2990, 'GBP')));
        $this->assertTrue($business->priceFor('USD')->equals(Money::ofMinor(3790, 'USD')));

        $premium = $plans->get(PlanSlug::Premium);
        $this->assertTrue($premium->priceFor('HUF')->equals(Money::ofMinor(24990, 'HUF')));
        $this->assertTrue($premium->priceFor('EUR')->equals(Money::ofMinor(6790, 'EUR')));
        $this->assertTrue($premium->priceFor('GBP')->equals(Money::ofMinor(5790, 'GBP')));
        $this->assertTrue($premium->priceFor('USD')->equals(Money::ofMinor(7290, 'USD')));

        $friend = $plans->get(PlanSlug::Friend);
        $this->assertFalse($friend->isPublic);
        $this->assertTrue($friend->priceFor('HUF')->isZero());
        $this->assertTrue($friend->priceFor('EUR')->isZero());
        $this->assertTrue($friend->priceFor('GBP')->isZero());
        $this->assertTrue($friend->priceFor('USD')->isZero());

        $marketplace = $plans->getAddon(AddonSlug::Marketplace);
        $this->assertTrue($marketplace->priceFor('HUF')->equals(Money::ofMinor(1000, 'HUF')));
        $this->assertTrue($marketplace->priceFor('EUR')->equals(Money::ofMinor(300, 'EUR')));
        $this->assertTrue($marketplace->priceFor('GBP')->equals(Money::ofMinor(300, 'GBP')));
        $this->assertTrue($marketplace->priceFor('USD')->equals(Money::ofMinor(300, 'USD')));

        $ai = $plans->getAddon(AddonSlug::Ai);
        $this->assertTrue($ai->priceFor('HUF')->equals(Money::ofMinor(1000, 'HUF')));
        $this->assertTrue($ai->priceFor('EUR')->equals(Money::ofMinor(300, 'EUR')));
    }

    public function test_the_d29_structure_gates_manufacturing_to_premium_and_the_addon(): void
    {
        $this->app->make(PlanSeeder::class)->run();
        $plans = $this->app->make(PlanRepository::class);

        $business = $plans->get(PlanSlug::Business);
        $premium = $plans->get(PlanSlug::Premium);

        $this->assertNotContains('manufacturing', $business->defaultModules);
        $this->assertContains('manufacturing', $premium->defaultModules);
        $this->assertSame(3, $business->defaultLimits['users']);
        $this->assertSame(1500, $business->defaultLimits['products']);
        $this->assertSame(1, $business->defaultLimits['locations']);
        $this->assertSame(10, $premium->defaultLimits['users']);
        $this->assertNull($premium->defaultLimits['products']);
        $this->assertSame(3, $premium->defaultLimits['locations']);
        $this->assertTrue($plans->getAddon(AddonSlug::Manufacturing)->priceFor('HUF')->equals(Money::ofMinor(6990, 'HUF')));
        $starter = $plans->get(PlanSlug::Starter);
        $this->assertSame(1, $starter->defaultLimits['users']);
        $this->assertSame(500, $starter->defaultLimits['products']);
        $this->assertContains('channels-woocommerce', $starter->defaultModules);
        $this->assertNotContains('manufacturing', $starter->defaultModules);
        $this->assertTrue($plans->get(PlanSlug::Enterprise)->priceFor('HUF')->isZero());
        $this->assertFalse($plans->get(PlanSlug::Enterprise)->isPublic);
    }

    public function test_the_d29_migration_moves_existing_plans_without_touching_subscriptions(): void
    {
        $this->app->make(PlanSeeder::class)->run();
        Plan::query()->where('slug', 'business')->update([
            'prices' => ['HUF' => 7990, 'EUR' => 1990, 'GBP' => 1790, 'USD' => 2190],
            'default_limits' => ['locations' => 3, 'registers' => 3, 'users' => 10, 'products' => 20000, 'storage_mb' => 5120],
            'sort_order' => 2,
        ]);
        Plan::query()->where('slug', 'start')->update(['is_public' => true, 'sort_order' => 1]);
        $planId = Plan::query()->where('slug', 'start')->firstOrFail()->id;

        $migration = require database_path('../modules/Core/database/migrations/2026_12_23_100000_apply_d29_plan_structure_to_core_plans.php');
        $tenant = Tenant::create(['name' => 'Existing Business']);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, PlanSlug::Business);

        $migration->up();
        $migration->up();

        $business = Plan::query()->where('slug', 'business')->firstOrFail();
        $this->assertSame(12990, $business->prices['HUF']);
        $this->assertSame(1500, $business->default_limits['products']);
        $this->assertSame(3, $business->default_limits['registers']);
        $this->assertNotContains('manufacturing', $business->default_modules);
        $this->assertContains('purchasing', $business->default_modules);

        $start = Plan::query()->where('slug', 'start')->firstOrFail();
        $this->assertSame($planId, $start->id);
        $this->assertFalse($start->is_public);

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, function (): void {
            $entitlements = $this->app->make(Entitlements::class);
            $this->assertTrue($entitlements->hasModule('manufacturing'));
            $this->assertSame(3, $entitlements->limit('locations'));
            $this->assertSame(10, $entitlements->limit('users'));
            $this->assertSame(20000, $entitlements->limit('products'));
        });

        $newTenant = Tenant::create(['name' => 'New Business']);
        $this->app->make(Entitlements::class)->assignPlanForTenant($newTenant->id, PlanSlug::Business);
        $this->app->make(ManagesTenantContext::class)->runAs($newTenant->id, function (): void {
            $entitlements = $this->app->make(Entitlements::class);
            $this->assertFalse($entitlements->hasModule('manufacturing'));
            $this->assertSame(1, $entitlements->limit('locations'));
            $this->assertSame(1500, $entitlements->limit('products'));
        });
    }

    public function test_the_d29_plans_carry_the_usage_limit_keys(): void
    {
        $this->app->make(PlanSeeder::class)->run();
        $plans = $this->app->make(PlanRepository::class);

        $starter = $plans->get(PlanSlug::Starter)->defaultLimits;
        $this->assertSame([100, 1, 0, 50, 50, 15], [$starter['orders_per_month'], $starter['webshop_channels'], $starter['ai_requests_per_month'], $starter['own_invoices_per_month'], $starter['invoice_emails_per_month'], $starter['channels.sync-interval']]);

        $business = $plans->get(PlanSlug::Business)->defaultLimits;
        $this->assertSame([1000, 1, 100, 100, 100, 5], [$business['orders_per_month'], $business['webshop_channels'], $business['ai_requests_per_month'], $business['own_invoices_per_month'], $business['invoice_emails_per_month'], $business['channels.sync-interval']]);

        $premium = $plans->get(PlanSlug::Premium)->defaultLimits;
        $this->assertSame([5000, 3, 500, 500, 500, 5], [$premium['orders_per_month'], $premium['webshop_channels'], $premium['ai_requests_per_month'], $premium['own_invoices_per_month'], $premium['invoice_emails_per_month'], $premium['channels.sync-interval']]);
    }

    public function test_the_limit_key_migration_adds_missing_keys_keeps_set_values_and_down_removes_them(): void
    {
        $this->app->make(PlanSeeder::class)->run();
        $plan = Plan::query()->where('slug', 'business')->firstOrFail();
        $plan->default_limits = ['locations' => 1, 'users' => 3, 'orders_per_month' => 777];
        $plan->save();

        $migration = require database_path('../modules/Core/database/migrations/2026_12_24_100000_add_d29_limit_keys_to_core_plans.php');
        $migration->up();
        $migration->up();

        $limits = Plan::query()->where('slug', 'business')->firstOrFail()->default_limits;
        $this->assertSame(777, $limits['orders_per_month']);
        $this->assertSame(1, $limits['webshop_channels']);
        $this->assertSame(5, $limits['channels.sync-interval']);

        $migration->down();

        $this->assertArrayNotHasKey('webshop_channels', Plan::query()->where('slug', 'business')->firstOrFail()->default_limits);
        $this->assertSame(777, Plan::query()->where('slug', 'business')->firstOrFail()->default_limits['orders_per_month']);
        $this->assertSame(3, Plan::query()->where('slug', 'business')->firstOrFail()->default_limits['users']);
    }

    public function test_addon_eligibility_blocks_new_ineligible_addons_but_keeps_held_ones(): void
    {
        $this->app->make(PlanSeeder::class)->run();
        $entitlements = $this->app->make(Entitlements::class);

        foreach ([AddonSlug::Ai, AddonSlug::ExtraUser, AddonSlug::ExtraChannel, AddonSlug::AiPack, AddonSlug::Marketplace, AddonSlug::Manufacturing] as $addon) {
            $starter = Tenant::create(['name' => 'Starter '.$addon->value]);

            try {
                $entitlements->assignPlanForTenant($starter->id, PlanSlug::Starter, [$addon]);
                $this->fail($addon->value.' must not be addable to Starter.');
            } catch (AddonNotEligible) {
                $this->addToAssertionCount(1);
            }
        }

        $starter = Tenant::create(['name' => 'Starter Location']);
        $entitlements->assignPlanForTenant($starter->id, PlanSlug::Starter, [AddonSlug::ExtraLocation]);
        $this->app->make(ManagesTenantContext::class)->runAs($starter->id, function () use ($entitlements): void {
            $this->assertSame(2, $entitlements->limit('locations'));
        });

        $business = Tenant::create(['name' => 'Business Extras']);
        $entitlements->assignPlanForTenant($business->id, PlanSlug::Business, [AddonSlug::ExtraUser, AddonSlug::ExtraChannel, AddonSlug::AiPack, AddonSlug::Manufacturing]);
        $this->app->make(ManagesTenantContext::class)->runAs($business->id, function () use ($entitlements): void {
            $this->assertSame(4, $entitlements->limit('users'));
            $this->assertSame(2, $entitlements->limit('webshop_channels'));
            $this->assertSame(1100, $entitlements->limit('ai_requests_per_month'));
            $this->assertTrue($entitlements->hasModule('manufacturing'));
        });

        $entitlements->assignPlanForTenant($business->id, PlanSlug::Premium, [AddonSlug::ExtraUser, AddonSlug::ExtraChannel, AddonSlug::AiPack, AddonSlug::Manufacturing]);
        $entitlements->setAddonsForTenant($business->id, [AddonSlug::ExtraUser, AddonSlug::ExtraChannel, AddonSlug::AiPack, AddonSlug::Manufacturing]);

        $this->assertTrue($this->app->make(PlanRepository::class)->getAddon(AddonSlug::ExtraUser)->priceFor('HUF')->equals(Money::ofMinor(2490, 'HUF')));
        $this->assertTrue($this->app->make(PlanRepository::class)->getAddon(AddonSlug::AiPack)->priceFor('HUF')->equals(Money::ofMinor(4990, 'HUF')));
        $this->assertTrue($this->app->make(PlanRepository::class)->getAddon(AddonSlug::ExtraLocation)->priceFor('HUF')->equals(Money::ofMinor(2990, 'HUF')));
    }

    public function test_a_held_addon_survives_a_plan_change_that_makes_it_ineligible_but_cannot_be_added_again(): void
    {
        $this->app->make(PlanSeeder::class)->run();
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $tenant = Tenant::create(['name' => 'Downgraded Shop']);
        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Premium, [AddonSlug::ExtraUser, AddonSlug::AiPack]);

        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Starter, [AddonSlug::ExtraUser, AddonSlug::AiPack]);

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $this->assertSame(2, $entitlements->limit('users'));
            $this->assertSame(1000, $entitlements->limit('ai_requests_per_month'));
        });

        $entitlements->setAddonsForTenant($tenant->id, [AddonSlug::ExtraUser]);

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $this->assertSame(2, $entitlements->limit('users'));
            $this->assertSame(0, $entitlements->limit('ai_requests_per_month'));
        });

        $entitlements->setAddonsForTenant($tenant->id, []);

        try {
            $entitlements->setAddonsForTenant($tenant->id, [AddonSlug::ExtraUser]);
            $this->fail('A released ineligible add-on must not be added back.');
        } catch (AddonNotEligible) {
            $this->addToAssertionCount(1);
        }

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $this->assertSame(1, $entitlements->limit('users'));
        });
    }

    public function test_the_eligibility_migration_is_re_runnable(): void
    {
        $migration = require database_path('../modules/Core/database/migrations/2026_12_25_100000_add_eligible_plans_to_core_addons.php');

        $migration->down();
        $migration->down();
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasColumn('core_addons', 'eligible_plans'));
        $this->assertSame(['business'], Addon::query()->where('slug', 'manufacturing')->first()?->eligible_plans);
    }

    public function test_the_d29_migration_down_restores_the_previous_plan_rows(): void
    {
        $this->app->make(PlanSeeder::class)->run();
        $migration = require database_path('../modules/Core/database/migrations/2026_12_23_100000_apply_d29_plan_structure_to_core_plans.php');

        $migration->down();

        $business = Plan::query()->where('slug', 'business')->firstOrFail();
        $this->assertSame(7990, $business->prices['HUF']);
        $this->assertSame(20000, $business->default_limits['products']);
        $this->assertSame(3, $business->default_limits['locations']);
        $this->assertContains('manufacturing', $business->default_modules);
        $this->assertSame(14990, Plan::query()->where('slug', 'premium')->firstOrFail()->prices['HUF']);
        $this->assertSame(50, Plan::query()->where('slug', 'premium')->firstOrFail()->default_limits['users']);
        $this->assertTrue(Plan::query()->where('slug', 'start')->firstOrFail()->is_public);
    }

    public function test_the_manufacturing_migration_adds_the_module_to_existing_paid_plans_once(): void
    {
        Plan::query()->whereIn('slug', ['business', 'premium', 'friend'])->get()->each(static function (Plan $plan): void {
            $plan->default_modules = array_values(array_diff($plan->default_modules, ['manufacturing']));
            $plan->save();
        });

        $migration = require database_path('../modules/Core/database/migrations/2026_12_19_100000_add_manufacturing_to_core_plan_modules.php');
        $migration->up();
        $migration->up();

        foreach (['business', 'premium', 'friend'] as $slug) {
            $modules = Plan::query()->where('slug', $slug)->firstOrFail()->default_modules;

            $this->assertSame(1, count(array_keys($modules, 'manufacturing', true)), $slug);
            $this->assertContains('purchasing', $modules);
        }

        $this->assertNotContains('manufacturing', Plan::query()->where('slug', 'start')->firstOrFail()->default_modules);

        $migration->down();

        $this->assertContains('manufacturing', Plan::query()->where('slug', 'business')->firstOrFail()->default_modules);
    }

    public function test_the_channels_migration_adds_the_module_to_existing_paid_plans_once(): void
    {
        Plan::query()->whereIn('slug', ['business', 'premium', 'friend'])->get()->each(static function (Plan $plan): void {
            $plan->default_modules = array_values(array_diff($plan->default_modules, ['channels']));
            $plan->save();
        });

        $migration = require database_path('../modules/Core/database/migrations/2026_12_21_100000_add_channels_to_core_plan_modules.php');
        $migration->up();
        $migration->up();

        foreach (['business', 'premium', 'friend'] as $slug) {
            $modules = Plan::query()->where('slug', $slug)->firstOrFail()->default_modules;

            $this->assertSame(1, count(array_keys($modules, 'channels', true)), $slug);
            $this->assertContains('channels-woocommerce', $modules);
        }

        $this->assertNotContains('channels', Plan::query()->where('slug', 'start')->firstOrFail()->default_modules);

        $migration->down();

        $this->assertContains('channels', Plan::query()->where('slug', 'business')->firstOrFail()->default_modules);
    }

    public function test_plans_differ_in_modules_features_and_limits(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $startTenant = Tenant::create(['name' => 'Start Shop']);
        $businessTenant = Tenant::create(['name' => 'Business Shop']);
        $premiumTenant = Tenant::create(['name' => 'Premium Chain']);
        $friendTenant = Tenant::create(['name' => 'Friend Shop']);

        $entitlements->assignPlanForTenant($startTenant->id, PlanSlug::Start);
        $entitlements->assignPlanForTenant($businessTenant->id, PlanSlug::Business);
        $entitlements->assignPlanForTenant($premiumTenant->id, PlanSlug::Premium);
        $entitlements->assignPlanForTenant($friendTenant->id, PlanSlug::Friend);

        $context->runAs($startTenant->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('pos'));
            $this->assertTrue($entitlements->hasModule('catalog'));
            $this->assertTrue($entitlements->hasModule('invoicing'));
            $this->assertFalse($entitlements->hasModule('loyalty'));
            $this->assertFalse($entitlements->hasModule('manufacturing'));
            $this->assertFalse($entitlements->hasModule('channels'));
            $this->assertFalse($entitlements->hasModule('channels-woocommerce'));
            $this->assertFalse($entitlements->hasModule('api'));
            $this->assertFalse($entitlements->canUseFeature('pos.cash-management'));
            $this->assertFalse($entitlements->canUseFeature('core.custom-roles'));
            $this->assertSame(1, $entitlements->limit('locations'));
            $this->assertSame(1, $entitlements->limit('registers'));
            $this->assertSame(2, $entitlements->limit('users'));
            $this->assertSame(2000, $entitlements->limit('products'));
            $this->assertSame(2048, $entitlements->limit('storage_mb'));
            $this->assertSame(0, $entitlements->limit('marketplace_channels'));
            $this->assertSame(0, $entitlements->limit('ai_monthly_budget_cents'));
        });

        $context->runAs($businessTenant->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('loyalty'));
            $this->assertTrue($entitlements->hasModule('purchasing'));
            $this->assertFalse($entitlements->hasModule('manufacturing'));
            $this->assertTrue($entitlements->hasModule('channels'));
            $this->assertTrue($entitlements->hasModule('channels-woocommerce'));
            $this->assertTrue($entitlements->canUseFeature('pos.cash-management'));
            $this->assertTrue($entitlements->canUseFeature('reports.advanced'));
            $this->assertFalse($entitlements->hasModule('api'));
            $this->assertFalse($entitlements->canUseFeature('core.custom-roles'));
            $this->assertSame(1, $entitlements->limit('locations'));
            $this->assertSame(3, $entitlements->limit('registers'));
            $this->assertSame(3, $entitlements->limit('users'));
            $this->assertSame(1500, $entitlements->limit('products'));
            $this->assertSame(5120, $entitlements->limit('storage_mb'));
        });

        $context->runAs($premiumTenant->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('api'));
            $this->assertTrue($entitlements->hasModule('manufacturing'));
            $this->assertTrue($entitlements->hasModule('channels'));
            $this->assertTrue($entitlements->canUseFeature('core.custom-roles'));
            $this->assertTrue($entitlements->canUseFeature('support.priority'));
            $this->assertFalse($entitlements->hasModule('marketplace'));
            $this->assertFalse($entitlements->hasModule('ai'));
            $this->assertSame(3, $entitlements->limit('locations'));
            $this->assertSame(15, $entitlements->limit('registers'));
            $this->assertSame(10, $entitlements->limit('users'));
            $this->assertNull($entitlements->limit('products'));
            $this->assertSame(20480, $entitlements->limit('storage_mb'));
        });

        $context->runAs($friendTenant->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('api'));
            $this->assertTrue($entitlements->canUseFeature('core.custom-roles'));
            $this->assertFalse($entitlements->canUseFeature('support.priority'));
            $this->assertTrue($entitlements->hasModule('marketplace'));
            $this->assertTrue($entitlements->hasModule('ai'));
            $this->assertSame(['ai', 'marketplace'], $entitlements->activeAddons());
            $this->assertSame(100, $entitlements->limit('locations'));
            $this->assertSame(1000000, $entitlements->limit('products'));
            $this->assertSame(23552, $entitlements->limit('storage_mb'));
            $this->assertNull($entitlements->limit('marketplace_channels'));
            $this->assertSame(10000, $entitlements->limit('marketplace_monthly_orders'));
            $this->assertSame(500, $entitlements->limit('ai_monthly_budget_cents'));
        });
    }

    public function test_marketplace_and_ai_addons_scale_by_plan_and_emit_plan_changed_event(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $startTenant = Tenant::create(['name' => 'Start MP']);
        $businessTenant = Tenant::create(['name' => 'Business MP']);
        $premiumTenant = Tenant::create(['name' => 'Premium MP']);

        Event::fake([PlanChanged::class]);

        $entitlements->assignPlanForTenant($startTenant->id, PlanSlug::Start, [AddonSlug::Marketplace], actor: 'admin@test', source: 'phpunit');
        $entitlements->assignPlanForTenant($businessTenant->id, PlanSlug::Business, [AddonSlug::Marketplace, AddonSlug::Ai]);
        $entitlements->assignPlanForTenant($premiumTenant->id, PlanSlug::Premium, [AddonSlug::Marketplace]);

        Event::assertDispatched(PlanChanged::class, function (PlanChanged $event) use ($startTenant): bool {
            return $event->tenantId === $startTenant->id
                && $event->previousPlan === null
                && $event->newPlan === 'start'
                && $event->newAddons === ['marketplace'];
        });

        $context->runAs($startTenant->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('marketplace'));
            $this->assertTrue($entitlements->canUseFeature('marketplace.sync'));
            $this->assertFalse($entitlements->hasModule('ai'));
            $this->assertSame(2, $entitlements->limit('marketplace_channels'));
            $this->assertSame(300, $entitlements->limit('marketplace_monthly_orders'));
            $this->assertSame(5120, $entitlements->limit('storage_mb'));
        });

        $context->runAs($businessTenant->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('marketplace'));
            $this->assertTrue($entitlements->hasModule('ai'));
            $this->assertTrue($entitlements->canUseFeature('ai.copilot'));
            $this->assertSame(5, $entitlements->limit('marketplace_channels'));
            $this->assertSame(2000, $entitlements->limit('marketplace_monthly_orders'));
            $this->assertSame(8192, $entitlements->limit('storage_mb'));
            $this->assertSame(150, $entitlements->limit('ai_monthly_budget_cents'));
        });

        $context->runAs($premiumTenant->id, function () use ($entitlements): void {
            $this->assertNull($entitlements->limit('marketplace_channels'));
            $this->assertSame(10000, $entitlements->limit('marketplace_monthly_orders'));
            $this->assertSame(23552, $entitlements->limit('storage_mb'));
        });

        $entitlements->setAddonsForTenant($startTenant->id, []);

        $context->runAs($startTenant->id, function () use ($entitlements): void {
            $this->assertFalse($entitlements->hasModule('marketplace'));
            $this->assertSame(0, $entitlements->limit('marketplace_channels'));
            $this->assertSame(2048, $entitlements->limit('storage_mb'));
        });
    }
}
