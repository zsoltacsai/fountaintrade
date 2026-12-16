<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Lifecycle;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Lifecycle\LifecycleRunner;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class GraceAndReadOnlyTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableBilling();
        $this->enableFeature('core.invitations');
        $this->enableFeature('core.members');
    }

    private function manager(): SubscriptionManager
    {
        return $this->app->make(SubscriptionManager::class);
    }

    private function runner(): LifecycleRunner
    {
        return $this->app->make(LifecycleRunner::class);
    }

    private function mode(int $tenantId): TenantAccessMode
    {
        return $this->app->make(TenantAccess::class)->mode($tenantId);
    }

    private function statusOf(int $tenantId): SubscriptionStatus
    {
        return Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail()->status;
    }

    public function test_a_failed_payment_starts_a_seven_day_grace_period_with_full_access(): void
    {
        $this->enableFeature('billing.enforcement');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'starter');

        $data = $this->manager()->failPayment($tenantId, 'provider:test');

        $this->assertSame(SubscriptionStatus::PastDue, $data->status);
        $this->assertEqualsWithDelta(CarbonImmutable::now()->addDays(7)->timestamp, $data->graceEndsAt?->timestamp, 5);
        $this->assertSame(TenantAccessMode::Full, $this->mode($tenantId));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.payment.failed')->count());
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $owner->id)->where('data', 'like', '%grace_started%')->count());
    }

    public function test_the_grace_period_expires_into_read_only_once_and_a_payment_restores_full_access(): void
    {
        $this->enableFeature('billing.enforcement');
        [$tenantId] = $this->tenantWithMember();
        $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $this->manager()->failPayment($tenantId, 'provider:test');

        $this->assertSame(0, $this->runner()->run(CarbonImmutable::now()->addDays(6))['grace_expired']);
        $this->assertSame(SubscriptionStatus::PastDue, $this->statusOf($tenantId));

        $first = $this->runner()->run(CarbonImmutable::now()->addDays(8));
        $second = $this->runner()->run(CarbonImmutable::now()->addDays(8));

        $this->assertSame(1, $first['grace_expired']);
        $this->assertSame(0, $second['grace_expired']);
        $this->assertSame(SubscriptionStatus::Suspended, $this->statusOf($tenantId));
        $this->assertSame(TenantAccessMode::ReadOnly, $this->mode($tenantId));
        $this->assertSame(1, DB::table('billing_subscription_events')->where('event', 'subscription_grace_expired')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.grace.expired')->count());

        $this->manager()->recoverPayment($tenantId, 'provider:test');

        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
        $this->assertSame(TenantAccessMode::Full, $this->mode($tenantId));
        $this->assertNull(Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->sole()->grace_ends_at);
    }

    public function test_without_the_enforcement_flag_the_mode_is_recorded_but_not_enforced(): void
    {
        $this->enableFeature('core.invitations');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'premium', actor: 'test');
        $this->createSubscription($tenantId, SubscriptionStatus::PastDue, BillingMode::Paid, 'starter')
            ->forceFill(['grace_ends_at' => now()->subDay()])->save();

        $this->runner()->run(CarbonImmutable::now());
        $this->actAsTenant($tenantId);

        $this->assertSame(SubscriptionStatus::Suspended, $this->statusOf($tenantId));
        $this->assertSame(TenantAccessMode::ReadOnly, $this->mode($tenantId));
        $this->actingAs($owner)->postJson('/app/invitations', ['email' => 'free@example.com', 'role' => 'manager'])->assertCreated();
    }

    public function test_the_grace_reminders_go_out_once_on_day_three_and_six(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $this->manager()->failPayment($tenantId, 'provider:test');

        $this->assertSame(0, $this->runner()->run(CarbonImmutable::now()->addDays(2))['reminders']);
        $this->assertSame(1, $this->runner()->run(CarbonImmutable::now()->addDays(3)->addHour())['reminders']);
        $this->assertSame(0, $this->runner()->run(CarbonImmutable::now()->addDays(4))['reminders']);
        $this->assertSame(1, $this->runner()->run(CarbonImmutable::now()->addDays(6)->addHour())['reminders']);
        $this->assertSame(2, DB::table('core_notifications')->where('notifiable_id', $owner->id)->where('data', 'like', '%grace_reminder%')->count());
    }

    public function test_a_comped_period_expires_into_suspended_and_reminds_before_the_end(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->administration()->grantComped($tenantId, 'friend', CarbonImmutable::now()->addDays(40), 1, 'Pilot');

        $this->assertSame(0, $this->runner()->run(CarbonImmutable::now())['reminders']);
        $this->assertSame(1, $this->runner()->run(CarbonImmutable::now()->addDays(15))['reminders']);
        $this->assertSame(0, $this->runner()->run(CarbonImmutable::now()->addDays(16))['reminders']);
        $this->assertSame(1, $this->runner()->run(CarbonImmutable::now()->addDays(34))['reminders']);
        $this->assertSame(1, $this->runner()->run(CarbonImmutable::now()->addDays(39)->addHours(2))['reminders']);

        $result = $this->runner()->run(CarbonImmutable::now()->addDays(41));

        $this->assertSame(1, $result['comps_expired']);
        $this->assertSame(SubscriptionStatus::Suspended, $this->statusOf($tenantId));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.comped.expired')->count());
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('friend', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });
    }

    public function test_a_suspended_workspace_can_read_but_not_change_anything(): void
    {
        $this->enableFeature('billing.enforcement');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->administration()->grantComped($tenantId, 'friend', null, 1, 'Pilot');
        $this->actAsTenant($tenantId);

        $payload = ['email' => 'new@example.com', 'role' => 'manager'];
        $this->actingAs($owner)->postJson('/app/invitations', $payload)->assertCreated();

        $this->manager()->suspend($tenantId, 1, 'Test suspension');

        $this->actingAs($owner)->getJson('/app/members')->assertOk();
        $this->actingAs($owner)->get('/app/billing')->assertOk();
        $this->actingAs($owner)->postJson('/app/invitations', ['email' => 'second@example.com', 'role' => 'manager'])
            ->assertForbidden()
            ->assertJsonPath('code', 'billing_read_only');
        $this->assertSame(1, DB::table('core_tenant_invitations')->count());

        $this->manager()->reactivate($tenantId, 1, 'Resolved');

        $this->actingAs($owner)->postJson('/app/invitations', ['email' => 'third@example.com', 'role' => 'manager'])->assertCreated();
    }

    public function test_a_billing_page_action_is_still_allowed_while_read_only(): void
    {
        $this->enableFeature('billing.enforcement');
        $this->enableCoupons();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->administration()->grantComped($tenantId, 'friend', null, 1, 'Pilot');
        $this->manager()->suspend($tenantId, 1, 'Test');
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/redeem', ['code' => 'AAAA-BBBB-CCCC-DDDD'])->assertRedirect();
    }

    public function test_reactivation_is_refused_for_a_trial_and_an_ended_comped_period(): void
    {
        $this->enableFeature('billing.enforcement');
        [$trial] = $this->tenantWithMember();
        $this->createSubscription($trial, SubscriptionStatus::Suspended, BillingMode::Trial, 'business');
        [$comped] = $this->tenantWithMember();
        $this->createSubscription($comped, SubscriptionStatus::Suspended, BillingMode::Comped, 'friend', CarbonImmutable::now()->subDay());

        foreach ([$trial, $comped] as $tenantId) {
            try {
                $this->manager()->reactivate($tenantId, 1, 'Please');
                $this->fail('The reactivation must be refused.');
            } catch (InvalidSubscriptionTransition) {
                $this->assertSame(SubscriptionStatus::Suspended, $this->statusOf($tenantId));
            }
        }

        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'billing.subscription.transition_rejected')->count());
    }

    public function test_a_payment_failure_is_only_possible_for_a_paid_subscription(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->administration()->grantComped($tenantId, 'friend', null, 1, 'Pilot');

        $this->expectException(InvalidSubscriptionTransition::class);

        $this->manager()->failPayment($tenantId, 'provider:test');
    }

    public function test_the_admin_suspends_and_reactivates_with_a_reason(): void
    {
        $admin = $this->platformAdmin();
        [$tenantId] = $this->tenantWithMember();
        $this->administration()->grantComped($tenantId, 'friend', null, 1, 'Pilot');

        $this->actingAs($admin)->post("/admin/billing/tenants/{$tenantId}/suspend", ['reason' => 'Manual'])->assertNotFound();

        $this->enableFeature('billing.enforcement');

        $this->actingAs($admin)->postJson("/admin/billing/tenants/{$tenantId}/suspend", [])->assertUnprocessable();
        $this->actingAs($admin)->post("/admin/billing/tenants/{$tenantId}/suspend", ['reason' => 'Manual'])->assertRedirect();
        $this->assertSame(SubscriptionStatus::Suspended, $this->statusOf($tenantId));
        $this->assertSame(TenantAccessMode::ReadOnly, $this->mode($tenantId));

        $this->actingAs($admin)->post("/admin/billing/tenants/{$tenantId}/reactivate", ['reason' => 'Resolved'])->assertRedirect();
        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
        $this->assertSame(TenantAccessMode::Full, $this->mode($tenantId));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.subscription.suspended')->where('actor_id', $admin->id)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.subscription.reactivated')->count());
    }

    public function test_only_a_platform_admin_can_suspend(): void
    {
        $this->enableFeature('billing.enforcement');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->administration()->grantComped($tenantId, 'friend', null, 1, 'Pilot');

        $this->actingAs($owner)->post("/admin/billing/tenants/{$tenantId}/suspend", ['reason' => 'Nope'])->assertForbidden();
        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
    }

    public function test_the_banner_follows_the_state(): void
    {
        $this->enableFeature('billing.enforcement');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->get('/app/billing')->assertInertia(fn ($page) => $page->where('billing_banner', null));

        $this->manager()->failPayment($tenantId, 'provider:test');
        $this->actingAs($owner)->get('/app/billing')->assertInertia(fn ($page) => $page->where('billing_banner.kind', 'grace'));

        $this->manager()->expireGrace($tenantId);
        $this->actingAs($owner)->get('/app/billing')->assertInertia(fn ($page) => $page->where('billing_banner.kind', 'read_only'));
    }
}
