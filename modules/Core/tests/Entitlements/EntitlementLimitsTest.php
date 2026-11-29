<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\AddonSlug;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Events\TenantEntitlementOverridden;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Tests\TestCase;

final class EntitlementLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_within_limit_and_assert_within_limit_boundary_cases(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $tenant = Tenant::create(['name' => 'Boundary Store']);
        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Business);

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $limit = $entitlements->limit('locations');
            $this->assertSame(3, $limit);

            $this->assertTrue($entitlements->withinLimit('locations', $limit - 1));
            $this->assertTrue($entitlements->withinLimit('locations', $limit));
            $this->assertFalse($entitlements->withinLimit('locations', $limit + 1));

            $entitlements->assertWithinLimit('locations', $limit - 1);
            $entitlements->assertWithinLimit('locations', $limit);

            try {
                $entitlements->assertWithinLimit('locations', $limit + 1);
                $this->fail('Expected LimitExceeded when count is limit + 1.');
            } catch (LimitExceeded $exception) {
                $this->assertSame(403, $exception->getStatusCode());
                $this->assertSame('locations', $exception->limitKey);
                $this->assertSame(3, $exception->limit);
                $this->assertSame(4, $exception->currentCount);
                $this->assertSame('limit_exceeded', $exception->toArray()['error']);
            }
        });
    }

    public function test_admin_can_override_and_clear_limits_and_features(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $tenant = Tenant::create(['name' => 'Override Store']);
        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Start);

        Event::fake([TenantEntitlementOverridden::class]);

        $entitlements->setLimitOverrideForTenant($tenant->id, 'locations', 5, actor: 'admin@test', source: 'phpunit');
        $entitlements->setFeatureOverrideForTenant($tenant->id, 'core.custom-roles', true, actor: 'admin@test', source: 'phpunit');

        Event::assertDispatched(TenantEntitlementOverridden::class, 2);

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $this->assertSame(5, $entitlements->limit('locations'));
            $this->assertTrue($entitlements->withinLimit('locations', 4));
            $this->assertTrue($entitlements->withinLimit('locations', 5));
            $this->assertFalse($entitlements->withinLimit('locations', 6));
            $this->assertTrue($entitlements->canUseFeature('core.custom-roles'));
        });

        $entitlements->setLimitOverrideForTenant($tenant->id, 'locations', null);

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $this->assertNull($entitlements->limit('locations'));
            $this->assertTrue($entitlements->withinLimit('locations', 500));
            $entitlements->assertWithinLimit('locations', 500);
        });

        $entitlements->clearLimitOverrideForTenant($tenant->id, 'locations');
        $entitlements->clearFeatureOverrideForTenant($tenant->id, 'core.custom-roles');

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $this->assertSame(1, $entitlements->limit('locations'));
            $this->assertFalse($entitlements->withinLimit('locations', 2));
            $this->assertFalse($entitlements->canUseFeature('core.custom-roles'));
        });
    }

    public function test_unlimited_addon_limit_allows_any_count_and_unassigned_tenant_fails_closed(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $unassigned = Tenant::create(['name' => 'No Plan Store']);
        $premium = Tenant::create(['name' => 'Premium Store']);
        $entitlements->assignPlanForTenant($premium->id, PlanSlug::Premium, [AddonSlug::Marketplace]);

        $context->runAs($unassigned->id, function () use ($entitlements): void {
            $this->assertNull($entitlements->currentPlan());
            $this->assertSame(0, $entitlements->limit('locations'));
            $this->assertTrue($entitlements->withinLimit('locations', 0));
            $this->assertFalse($entitlements->withinLimit('locations', 1));
        });

        $context->runAs($premium->id, function () use ($entitlements): void {
            $this->assertNull($entitlements->limit('marketplace_channels'));
            $this->assertTrue($entitlements->withinLimit('marketplace_channels', 10000));
            $entitlements->assertWithinLimit('marketplace_channels', 10000);
        });
    }

    public function test_negative_count_is_rejected(): void
    {
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);
        $tenant = Tenant::create(['name' => 'Negative Count Store']);
        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Start);

        $context->runAs($tenant->id, function () use ($entitlements): void {
            $this->expectException(InvalidArgumentException::class);
            $entitlements->withinLimit('locations', -1);
        });
    }
}
