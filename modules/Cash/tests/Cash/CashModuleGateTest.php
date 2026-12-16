<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CashModuleGateTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    public function test_the_routes_are_hidden_while_the_flag_is_off(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->disableFeature('cash-management.sessions');

        $this->actingAs($manager)->getJson(route('cash.index'))->assertNotFound();
        $this->actingAs($manager)->get(route('cash.help'))->assertNotFound();
    }

    public function test_the_platform_default_turns_the_flag_on_without_a_stored_value_and_the_entitlement_still_applies(): void
    {
        $shipped = require dirname(__DIR__, 3).'/Core/config/features.php';
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(ManagesFeatureFlags::class)->forget('cash-management.sessions', FeatureScope::platform(), new FeatureChangeOrigin('test', 'phpunit'));
        config(['features.platform_defaults' => $shipped['platform_defaults']]);
        $this->actAsTenant($tenantId);

        $this->assertSame(0, DB::table('core_feature_flags')->where('flag', 'cash-management.sessions')->count());
        $this->actingAs($manager)->getJson(route('cash.index'))->assertOk();

        $this->disableFeature('cash-management.sessions');
        $this->actingAs($manager)->getJson(route('cash.index'))->assertNotFound();

        $this->app->make(ManagesFeatureFlags::class)->forget('cash-management.sessions', FeatureScope::platform(), new FeatureChangeOrigin('test', 'phpunit'));
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Start);
        $this->actingAs($manager)->getJson(route('cash.index'))->assertForbidden();
    }

    public function test_a_start_plan_tenant_is_refused_even_with_the_flag_on(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Start);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('cash.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('cash.registers.store'), ['location_id' => 1, 'name' => 'Desk'])->assertForbidden();
    }

    public function test_a_business_plan_tenant_with_the_flag_on_can_use_the_module(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('cash.index'))->assertOk();
    }

    public function test_the_service_refuses_writes_and_returns_nothing_without_the_entitlement(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $register = $this->createRegister($locationId);
        $this->openSession($register->id);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Start);
        $cash = $this->app->make(CashBook::class);

        $this->assertSame([], $cash->registers());
        $this->assertNull($cash->current($register->id));
        $this->assertNull($cash->recordSale($locationId, '1000', '#1', $manager->id));
        $this->assertNull($cash->recordRefund($locationId, '1000', 'return:#1', $manager->id));
        $this->assertSame(0, $cash->windowSummary(now()->subDay()->toImmutable(), now()->addDay()->toImmutable(), $locationId)->sessionCount);

        foreach ([
            fn () => $cash->createRegister($locationId, 'Other', 'HUF', $manager->id),
            fn () => $cash->open($register->id, '100', $manager->id),
            fn () => $cash->close(1, '100', $manager->id),
        ] as $write) {
            try {
                $write();
                $this->fail('Expected the module gate to refuse the write.');
            } catch (CashOperationRejected $exception) {
                $this->assertSame('module_unavailable', $exception->reason);
            }
        }

        $this->assertSame(0, DB::table('cash_movements')->count());
    }

    public function test_the_service_enforces_the_permission_for_every_user_driven_entry_point(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $cash = $this->app->make(CashBook::class);

        foreach ([
            fn () => $cash->createRegister($locationId, 'Desk', 'HUF', $accountant->id),
            fn () => $cash->sessions(),
            fn () => $cash->movements(),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected an authorization failure.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, DB::table('cash_registers')->count());
    }
}
