<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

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

        $this->assertCount(4, $all);
        $this->assertCount(3, $public);
        $this->assertSame(['start', 'business', 'premium', 'friend'], array_map(static fn ($plan): string => $plan->slug, $all));
        $this->assertSame(['start', 'business', 'premium'], array_map(static fn ($plan): string => $plan->slug, $public));
        $this->assertCount(2, $plans->allAddons());

        $start = $plans->get(PlanSlug::Start);
        $this->assertTrue($start->priceFor('HUF')->equals(Money::ofMinor(3990, 'HUF')));
        $this->assertTrue($start->priceFor('EUR')->equals(Money::ofMinor(1090, 'EUR')));
        $this->assertTrue($start->priceFor('GBP')->equals(Money::ofMinor(990, 'GBP')));
        $this->assertTrue($start->priceFor('USD')->equals(Money::ofMinor(1190, 'USD')));

        $business = $plans->get(PlanSlug::Business);
        $this->assertTrue($business->priceFor('HUF')->equals(Money::ofMinor(7990, 'HUF')));
        $this->assertTrue($business->priceFor('EUR')->equals(Money::ofMinor(1990, 'EUR')));
        $this->assertTrue($business->priceFor('GBP')->equals(Money::ofMinor(1790, 'GBP')));
        $this->assertTrue($business->priceFor('USD')->equals(Money::ofMinor(2190, 'USD')));

        $premium = $plans->get(PlanSlug::Premium);
        $this->assertTrue($premium->priceFor('HUF')->equals(Money::ofMinor(14990, 'HUF')));
        $this->assertTrue($premium->priceFor('EUR')->equals(Money::ofMinor(3990, 'EUR')));
        $this->assertTrue($premium->priceFor('GBP')->equals(Money::ofMinor(3490, 'GBP')));
        $this->assertTrue($premium->priceFor('USD')->equals(Money::ofMinor(4290, 'USD')));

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
            $this->assertTrue($entitlements->hasModule('manufacturing'));
            $this->assertTrue($entitlements->hasModule('channels'));
            $this->assertTrue($entitlements->hasModule('channels-woocommerce'));
            $this->assertTrue($entitlements->canUseFeature('pos.cash-management'));
            $this->assertTrue($entitlements->canUseFeature('reports.advanced'));
            $this->assertFalse($entitlements->hasModule('api'));
            $this->assertFalse($entitlements->canUseFeature('core.custom-roles'));
            $this->assertSame(3, $entitlements->limit('locations'));
            $this->assertSame(3, $entitlements->limit('registers'));
            $this->assertSame(10, $entitlements->limit('users'));
            $this->assertSame(20000, $entitlements->limit('products'));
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
            $this->assertSame(10, $entitlements->limit('locations'));
            $this->assertSame(15, $entitlements->limit('registers'));
            $this->assertSame(50, $entitlements->limit('users'));
            $this->assertSame(100000, $entitlements->limit('products'));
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
