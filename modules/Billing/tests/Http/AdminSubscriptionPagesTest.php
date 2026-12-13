<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Http;

use App\Models\User;
use FountainTrade\Billing\Contracts\SubscriptionAdministration;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminSubscriptionPagesTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableBilling();
        $this->admin = $this->platformAdmin();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        yield 'index' => ['get', '/admin/billing'];
        yield 'show' => ['get', '/admin/billing/tenants/1'];
        yield 'grant' => ['post', '/admin/billing/tenants/1/comped'];
        yield 'cancel' => ['post', '/admin/billing/tenants/1/cancel'];
    }

    #[DataProvider('routes')]
    public function test_regular_members_and_guests_are_rejected_without_a_change(string $method, string $path): void
    {
        [, $member] = $this->tenantWithMember(SystemRole::Owner);

        $this->{$method.'Json'}($path)->assertUnauthorized();
        $this->actingAs($member)->{$method.'Json'}($path)->assertForbidden();
        $this->assertSame(0, DB::table('billing_subscriptions')->count());
    }

    #[DataProvider('routes')]
    public function test_an_administrator_without_two_factor_is_sent_to_the_security_page(string $method, string $path): void
    {
        $this->admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

        $this->actingAs($this->admin)->{$method}($path)->assertRedirect(route('security.edit'));
        $this->assertSame(0, DB::table('billing_subscriptions')->count());
    }

    #[DataProvider('routes')]
    public function test_every_route_is_a_404_while_the_flag_is_off(string $method, string $path): void
    {
        $this->disableFeature('billing.subscriptions');

        $this->actingAs($this->admin)->{$method}($path)->assertNotFound();
    }

    public function test_the_index_lists_tenants_with_their_subscription_and_the_drift_marker(): void
    {
        $granted = $this->createTenant('Granted Store');
        $plain = $this->createTenant('Plain Store');
        $this->administration()->grantComped($granted, 'friend', null, $this->admin->id, 'Pilot');
        $this->app->make(Entitlements::class)->assignPlanForTenant($granted, 'starter', [], 'admin:other', 'admin');

        $this->actingAs($this->admin)
            ->get('/admin/billing?search=Store')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($granted, $plain): void {
                $page->component('admin/billing/Index')->has('tenants.data', 2);

                $rows = [];

                foreach ($page->toArray()['props']['tenants']['data'] as $row) {
                    $rows[$row['id']] = $row;
                }

                $this->assertSame('friend', $rows[$granted]['subscription']['plan']);
                $this->assertSame('active', $rows[$granted]['subscription']['status']);
                $this->assertTrue($rows[$granted]['drift']);
                $this->assertArrayNotHasKey('id', $rows[$granted]['subscription']);
                $this->assertNull($rows[$plain]['subscription']);
                $this->assertFalse($rows[$plain]['drift']);
            });
    }

    public function test_the_detail_shows_the_history_and_the_expected_versus_actual_entitlement(): void
    {
        $tenantId = $this->createTenant();
        $this->administration()->grantComped($tenantId, 'friend', null, $this->admin->id, 'Pilot');

        $this->actingAs($this->admin)
            ->get('/admin/billing/tenants/'.$tenantId)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/billing/Show')
                ->where('tenant.id', $tenantId)
                ->where('subscription.status', 'active')
                ->where('drift', null)
                ->has('events', 1)
                ->where('events.0.note', 'Pilot')
                ->where('events.0.source', 'admin:'.$this->admin->id)
                ->has('plans'));

        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'starter', ['extra-location'], 'admin:other', 'admin');

        $this->actingAs($this->admin)
            ->get('/admin/billing/tenants/'.$tenantId)
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('drift.expected_plan', 'friend')
                ->where('drift.actual_plan', 'starter')
                ->where('drift.actual_addons', ['extra-location']));
    }

    public function test_an_unknown_tenant_is_a_404(): void
    {
        $this->actingAs($this->admin)->get('/admin/billing/tenants/999999')->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/billing/tenants/999999/comped', [
            'plan' => 'friend',
            'reason' => 'No such tenant',
        ])->assertNotFound();
    }

    public function test_the_grant_form_needs_a_known_plan_a_future_date_and_a_reason(): void
    {
        $tenantId = $this->createTenant();

        $this->actingAs($this->admin)->postJson('/admin/billing/tenants/'.$tenantId.'/comped', [
            'plan' => 'nope',
            'comped_until' => now()->subDay()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['plan', 'comped_until', 'reason']);

        $this->assertSame(0, DB::table('billing_subscriptions')->count());
    }

    public function test_granting_and_cancelling_over_http_change_the_state_and_the_entitlements(): void
    {
        $tenantId = $this->createTenant();

        $this->actingAs($this->admin)
            ->post('/admin/billing/tenants/'.$tenantId.'/comped', [
                'plan' => 'friend',
                'comped_until' => now()->addMonth()->toDateString(),
                'reason' => 'Pilot partner',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-subscription-granted');

        $subscription = DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->sole();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('comped', $subscription->billing_mode);
        $this->assertSame('friend', DB::table('core_plans')->where('id', DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->value('plan_id'))->value('slug'));

        $this->actingAs($this->admin)
            ->post('/admin/billing/tenants/'.$tenantId.'/cancel', ['reason' => 'Pilot ended'])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-subscription-canceled');

        $this->assertSame('canceled', DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->value('status'));
    }

    public function test_an_impossible_cancellation_comes_back_as_an_error_without_a_change(): void
    {
        $tenantId = $this->createTenant();

        $this->actingAs($this->admin)
            ->from('/admin/billing/tenants/'.$tenantId)
            ->post('/admin/billing/tenants/'.$tenantId.'/cancel', ['reason' => 'Nothing to cancel'])
            ->assertRedirect('/admin/billing/tenants/'.$tenantId)
            ->assertSessionHasErrors('subscription');

        $this->assertSame(0, DB::table('billing_subscriptions')->count());
    }

    public function test_a_plan_that_disappears_between_validation_and_the_grant_comes_back_as_a_plan_error(): void
    {
        $tenantId = $this->createTenant();

        $this->mock(SubscriptionAdministration::class, function (MockInterface $mock): void {
            $mock->shouldReceive('grantComped')->once()->andThrow(PlanNotFound::slug('friend'));
        });

        $this->actingAs($this->admin)
            ->from('/admin/billing/tenants/'.$tenantId)
            ->post('/admin/billing/tenants/'.$tenantId.'/comped', ['plan' => 'friend', 'reason' => 'Pilot partner'])
            ->assertRedirect('/admin/billing/tenants/'.$tenantId)
            ->assertSessionHasErrors('plan');
    }
}
