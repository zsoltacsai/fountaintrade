<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Events\PlanChanged;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class BackfillTenantPlansTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_backfill_runs_after_the_plan_seed_in_the_expand_step(): void
    {
        $commands = config('deploy.expand_commands');

        $this->assertIsArray($commands);
        $this->assertContains('ft:tenants:backfill-plans', $commands);
        $this->assertGreaterThan(array_search('ft:plans:seed', $commands, true), array_search('ft:tenants:backfill-plans', $commands, true));
    }

    public function test_a_tenant_without_a_plan_gets_the_fallback_plan(): void
    {
        Event::fake([PlanChanged::class]);
        $tenant = Tenant::create(['name' => 'Planless']);

        $this->assertSame(0, $this->backfill());

        $entitlement = TenantEntitlement::withoutTenantScope()->where('tenant_id', $tenant->id)->with('plan')->firstOrFail();
        $this->assertSame('business', $entitlement->plan->slug);
        $this->assertSame('backfill:no-plan', $entitlement->changed_from);
        $this->assertSame('system', $entitlement->changed_by);

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, function (): void {
            $entitlements = $this->app->make(Entitlements::class);
            $this->assertTrue($entitlements->hasPlan());
            $this->assertSame(3, $entitlements->limit('users'));
            $this->assertSame(1, $entitlements->limit('locations'));
        });

        Event::assertDispatched(PlanChanged::class, static fn (PlanChanged $event): bool => $event->tenantId === $tenant->id
            && $event->previousPlan === null
            && $event->newPlan === 'business'
            && $event->source === 'backfill:no-plan');
    }

    public function test_a_tenant_that_already_has_a_plan_is_not_touched(): void
    {
        $tenant = Tenant::create(['name' => 'Friend Workspace']);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, 'friend', [], 'admin:1', 'admin');

        $this->assertSame(0, $this->backfill());

        $entitlement = TenantEntitlement::withoutTenantScope()->where('tenant_id', $tenant->id)->with('plan')->firstOrFail();
        $this->assertSame('friend', $entitlement->plan->slug);
        $this->assertSame('admin', $entitlement->changed_from);
    }

    public function test_the_backfill_is_idempotent(): void
    {
        Tenant::create(['name' => 'Planless']);

        $first = $this->backfill();

        Event::fake([PlanChanged::class]);

        $second = $this->backfill();

        $this->assertSame([0, 0], [$first, $second]);
        Event::assertNotDispatched(PlanChanged::class);
        $this->assertSame(1, TenantEntitlement::withoutTenantScope()->count());
    }

    public function test_a_soft_deleted_tenant_is_skipped(): void
    {
        $tenant = Tenant::create(['name' => 'Gone']);
        $tenant->delete();

        $this->assertSame(0, $this->backfill());

        $this->assertSame(0, TenantEntitlement::withoutTenantScope()->count());
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        Tenant::create(['name' => 'Planless']);

        $this->assertSame(0, Artisan::call('ft:tenants:backfill-plans', ['--dry-run' => true]));

        $this->assertSame(0, TenantEntitlement::withoutTenantScope()->count());
    }

    public function test_the_plan_can_be_chosen_with_the_option(): void
    {
        $tenant = Tenant::create(['name' => 'Planless']);

        $this->assertSame(0, Artisan::call('ft:tenants:backfill-plans', ['--plan' => 'premium']));

        $this->assertSame('premium', TenantEntitlement::withoutTenantScope()->where('tenant_id', $tenant->id)->with('plan')->firstOrFail()->plan->slug);
    }

    public function test_a_missing_plan_fails_without_assigning_anything(): void
    {
        Tenant::create(['name' => 'Planless']);

        $this->assertSame(1, Artisan::call('ft:tenants:backfill-plans', ['--plan' => 'platinum']));

        $this->assertSame(0, TenantEntitlement::withoutTenantScope()->count());
    }

    public function test_nothing_is_required_when_the_plan_catalogue_is_empty_and_every_tenant_has_a_plan(): void
    {
        $withPlans = $this->backfill();

        Plan::query()->delete();

        $withoutPlans = $this->backfill();

        $this->assertSame([0, 0], [$withPlans, $withoutPlans]);
    }

    private function backfill(): int
    {
        return Artisan::call('ft:tenants:backfill-plans');
    }
}
