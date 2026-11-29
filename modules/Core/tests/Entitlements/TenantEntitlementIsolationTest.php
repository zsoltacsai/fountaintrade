<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Events\TenantModuleEntitlementChanged;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantEntitlement;
use FountainTrade\Core\Models\TenantModule;
use FountainTrade\Core\Tests\Entitlements\Fixtures\EntitlementRecordingJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class TenantEntitlementIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        EntitlementRecordingJob::$observations = [];
    }

    public function test_enabling_and_disabling_a_module_is_strictly_isolated_per_tenant(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);

        $entitlements->assignPlanForTenant($tenantA->id, PlanSlug::Start);
        $entitlements->assignPlanForTenant($tenantB->id, PlanSlug::Start);

        Event::fake([TenantModuleEntitlementChanged::class]);

        $entitlements->enableModuleForTenant($tenantA->id, 'loyalty', actor: 'admin@test', source: 'phpunit');
        $entitlements->disableModuleForTenant($tenantB->id, 'pos', actor: 'admin@test', source: 'phpunit');

        Event::assertDispatched(TenantModuleEntitlementChanged::class, 2);

        $context->runAs($tenantA->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('loyalty'));
            $this->assertTrue($entitlements->canUseFeature('loyalty.points'));
            $this->assertTrue($entitlements->hasModule('pos'));
            $this->assertFalse($entitlements->canUseFeature('core.custom-roles'));
        });

        $context->runAs($tenantB->id, function () use ($entitlements): void {
            $this->assertFalse($entitlements->hasModule('loyalty'));
            $this->assertFalse($entitlements->canUseFeature('loyalty.points'));
            $this->assertFalse($entitlements->hasModule('pos'));
            $this->assertFalse($entitlements->canUseFeature('pos.offline'));
        });

        $entitlements->resetModuleForTenant($tenantB->id, 'pos');

        $context->runAs($tenantB->id, function () use ($entitlements): void {
            $this->assertTrue($entitlements->hasModule('pos'));
            $this->assertTrue($entitlements->canUseFeature('pos.offline'));
        });
    }

    public function test_eloquent_models_enforce_tenant_scope_and_isolation(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $tenantA = Tenant::create(['name' => 'Scoped A']);
        $tenantB = Tenant::create(['name' => 'Scoped B']);

        $entitlements->assignPlanForTenant($tenantA->id, PlanSlug::Start);
        $entitlements->assignPlanForTenant($tenantB->id, PlanSlug::Business);
        $entitlements->enableModuleForTenant($tenantA->id, 'loyalty');
        $entitlements->enableModuleForTenant($tenantB->id, 'api');

        $context->runAs($tenantA->id, function () use ($tenantA): void {
            $entitlementRows = TenantEntitlement::query()->get();
            $moduleRows = TenantModule::query()->get();

            $this->assertCount(1, $entitlementRows);
            $this->assertSame($tenantA->id, $entitlementRows->firstOrFail()->tenant_id);
            $this->assertCount(1, $moduleRows);
            $this->assertSame('loyalty', $moduleRows->firstOrFail()->module);
        });

        $this->expectException(MissingTenantContext::class);
        TenantModule::query()->get();
    }

    public function test_querying_entitlements_without_active_tenant_context_throws(): void
    {
        $entitlements = $this->app->make(Entitlements::class);

        $this->expectException(MissingTenantContext::class);
        $entitlements->hasModule('pos');
    }

    public function test_mutating_entitlements_for_unknown_tenant_throws(): void
    {
        $entitlements = $this->app->make(Entitlements::class);

        $this->expectException(MissingTenantContext::class);
        $entitlements->enableModuleForTenant(999999, 'loyalty');
    }

    public function test_queued_jobs_resolve_only_the_dispatched_tenants_entitlements(): void
    {
        config(['queue.default' => 'database']);

        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $tenantA = Tenant::create(['name' => 'Queue Tenant A']);
        $tenantB = Tenant::create(['name' => 'Queue Tenant B']);

        $entitlements->assignPlanForTenant($tenantA->id, PlanSlug::Business);
        $entitlements->assignPlanForTenant($tenantB->id, PlanSlug::Start);

        $context->runAs($tenantA->id, static function (): void {
            EntitlementRecordingJob::dispatch();
        });
        $context->runAs($tenantB->id, static function (): void {
            EntitlementRecordingJob::dispatch();
        });

        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);
        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);

        $this->assertSame([
            [
                'tenant_id' => (string) $tenantA->id,
                'has_loyalty' => true,
                'locations_limit' => 3,
            ],
            [
                'tenant_id' => (string) $tenantB->id,
                'has_loyalty' => false,
                'locations_limit' => 1,
            ],
        ], EntitlementRecordingJob::observations());
    }
}
