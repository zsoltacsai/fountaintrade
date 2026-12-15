<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Sales\ProductLookup;
use FountainTrade\Pos\Sales\SaleQuote;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

final class TillServiceGateTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_the_services_work_for_an_entitled_user_with_the_flag_on(): void
    {
        [, $locationId] = $this->till(SystemRole::Cashier);

        $this->assertSame([], $this->app->make(ProductLookup::class)->search('nothing', $locationId, 'en'));
        $this->assertSame(0, $this->app->make(SaleQuote::class)->calculate([], PaymentMethod::Card, null, 'en')['gross_total']);
    }

    public function test_a_direct_call_with_the_flag_off_is_denied(): void
    {
        [, $locationId] = $this->till(SystemRole::Cashier, enableFlag: false);

        $this->assertDenied(fn () => $this->app->make(ProductLookup::class)->byCode('123', $locationId, 'en'));
        $this->assertDenied(fn () => $this->app->make(ProductLookup::class)->search('cola', $locationId, 'en'));
        $this->assertDenied(fn () => $this->app->make(SaleQuote::class)->calculate([], PaymentMethod::Card, null, 'en'));
    }

    public function test_a_direct_call_without_the_pos_entitlement_is_denied(): void
    {
        [, $locationId] = $this->till(SystemRole::Cashier, plan: null);

        $this->assertDenied(fn () => $this->app->make(ProductLookup::class)->byCode('123', $locationId, 'en'));
        $this->assertDenied(fn () => $this->app->make(ProductLookup::class)->search('cola', $locationId, 'en'));
        $this->assertDenied(fn () => $this->app->make(SaleQuote::class)->calculate([], PaymentMethod::Card, null, 'en'));
    }

    public function test_a_direct_call_without_the_sell_permission_is_denied(): void
    {
        [, $locationId] = $this->till(SystemRole::Accountant);

        $this->assertDenied(fn () => $this->app->make(ProductLookup::class)->byCode('123', $locationId, 'en'));
        $this->assertDenied(fn () => $this->app->make(ProductLookup::class)->search('cola', $locationId, 'en'));
        $this->assertDenied(fn () => $this->app->make(SaleQuote::class)->calculate([], PaymentMethod::Card, null, 'en'));
    }

    public function test_a_direct_call_without_a_signed_in_user_is_denied(): void
    {
        [, $locationId] = $this->till(SystemRole::Cashier);
        $this->app['auth']->guard()->logout();

        $this->assertDenied(fn () => $this->app->make(ProductLookup::class)->byCode('123', $locationId, 'en'));
    }

    private function assertDenied(callable $call): void
    {
        try {
            $call();
        } catch (AuthorizationException|AccessDeniedHttpException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The service call was not denied.');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function till(SystemRole $role, bool $enableFlag = true, ?PlanSlug $plan = PlanSlug::Premium): array
    {
        [$tenantId, $user] = $this->tenantWithMember($role);

        if ($plan !== null) {
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan);
        } else {
            DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->delete();
            $this->app->make(Entitlements::class)->forget($tenantId);
        }

        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        if ($enableFlag) {
            $this->enableFeature('pos.barcode-sale');
        }

        $this->actingAs($user);

        return [$tenantId, $locationId];
    }
}
