<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Lifecycle\BillingDataPurger;
use FountainTrade\Billing\Lifecycle\LifecycleRunner;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionChange;
use FountainTrade\Billing\Payments\ProviderRequestFailed;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class SubscriptionChangesTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
        $this->seedPrices();
    }

    /**
     * @return array{0: int, 1: User, 2: ProviderSubscriptionState}
     */
    private function paidTenant(string $plan = 'starter', BillingCycle $cycle = BillingCycle::Monthly, SubscriptionStatus $status = SubscriptionStatus::Active): array
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $subscription = $this->createSubscription($tenantId, $status, BillingMode::Paid, $plan);
        $state = $this->fake()->createSubscription($subscription->public_id, $plan, CarbonImmutable::now()->addDays(20), false, 5990, 'HUF', $cycle->value);
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => $state->ref,
            'livemode' => false,
            'provider_status' => 'active',
            'current_period_end' => CarbonImmutable::now()->addDays(20),
        ]));

        return [$tenantId, $owner, $state];
    }

    private function scheduledChange(int $tenantId): ?SubscriptionChange
    {
        return SubscriptionChange::withoutTenantScope()->where('tenant_id', $tenantId)->where('status', SubscriptionChange::SCHEDULED)->first();
    }

    public function test_the_owner_schedules_a_cancellation_for_the_end_of_the_period(): void
    {
        [$tenantId, $owner, $state] = $this->paidTenant();

        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect(route('billing.overview'));

        $change = $this->scheduledChange($tenantId);
        $this->assertNotNull($change);
        $this->assertSame(SubscriptionChange::CANCEL, $change->kind);
        $this->assertSame($tenantId, $change->scheduled_tenant_id);
        $this->assertSame('user:'.$owner->id, $change->source);
        $this->assertTrue($change->effective_at?->isFuture() ?? false);
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame([['ref' => $state->ref, 'cancel' => true, 'key' => 'billing:cancel:'.$change->id]], $this->fake()->cancelCalls());

        $audit = DB::table('core_audit_logs')->where('action', 'billing.cancellation.scheduled')->sole();
        $this->assertSame('billing_subscription', $audit->subject_type);

        $this->actingAs($owner)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page
            ->where('cancellation.scheduled', true)
            ->where('cancellation.can_cancel', false)
            ->where('cancellation.can_withdraw', true)
            ->where('can_change_plan', false));
    }

    public function test_scheduling_twice_keeps_one_cancellation_and_one_provider_call(): void
    {
        [$tenantId, $owner] = $this->paidTenant();

        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();
        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();

        $this->assertSame(1, SubscriptionChange::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->assertCount(1, $this->fake()->cancelCalls());
    }

    public function test_the_cancellation_can_be_withdrawn_and_the_provider_flag_is_cleared(): void
    {
        [$tenantId, $owner, $state] = $this->paidTenant();
        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();

        $this->actingAs($owner)->delete('/app/billing/cancellation')->assertRedirect(route('billing.overview'));

        $this->assertNull($this->scheduledChange($tenantId));
        $this->assertSame(SubscriptionChange::WITHDRAWN, SubscriptionChange::withoutTenantScope()->sole()->status);
        $this->assertFalse($this->fake()->retrieveSubscription($state->ref)->cancelAtPeriodEnd);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.cancellation.withdrawn')->count());

        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();
        $this->assertNotNull($this->scheduledChange($tenantId));
    }

    public function test_a_provider_failure_leaves_no_scheduled_cancellation(): void
    {
        [$tenantId, $owner] = $this->paidTenant();
        $this->fake()->failChanges();

        $this->actingAs($owner)->post('/app/billing/cancellation')
            ->assertSessionHasErrors(['cancellation' => __('billing::changes.errors.provider_error')]);

        $this->assertNull($this->scheduledChange($tenantId));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'billing.cancellation.scheduled')->count());
    }

    public function test_the_provider_cancellation_at_the_period_end_cancels_locally_and_closes_the_schedule(): void
    {
        [$tenantId, $owner, $state] = $this->paidTenant();
        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Canceled);
        $this->postWebhook($this->webhookEvent('evt_end', 'subscription_canceled', $state->ref))->assertOk();

        $this->assertSame(SubscriptionStatus::Canceled, $this->subscriptionOf($tenantId)->status);
        $this->assertSame(SubscriptionChange::APPLIED, SubscriptionChange::withoutTenantScope()->sole()->status);
        $this->assertNull(SubscriptionChange::withoutTenantScope()->sole()->scheduled_tenant_id);
    }

    public function test_a_trial_cancellation_ends_as_canceled_not_suspended(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');
        $subscription->forceFill(['trial_ends_at' => CarbonImmutable::now()->addDays(5)])->save();

        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();

        $this->assertSame([], $this->fake()->cancelCalls());
        $this->assertSame(SubscriptionStatus::Trialing, $this->subscriptionOf($tenantId)->status);
        $this->assertNotNull($this->scheduledChange($tenantId)?->effective_at);

        Subscription::withoutTenantScope()->whereKey($subscription->id)->update(['trial_ends_at' => CarbonImmutable::now()->subMinute()]);
        $this->app->make(LifecycleRunner::class)->run(CarbonImmutable::now());

        $this->assertSame(SubscriptionStatus::Canceled, $this->subscriptionOf($tenantId)->status);
        $this->assertSame(SubscriptionChange::APPLIED, SubscriptionChange::withoutTenantScope()->sole()->status);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.cancellation.applied')->count());
    }

    public function test_an_unscheduled_trial_still_expires_into_suspension(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');
        $subscription->forceFill(['trial_ends_at' => CarbonImmutable::now()->subMinute()])->save();

        $this->app->make(LifecycleRunner::class)->run(CarbonImmutable::now());

        $this->assertSame(SubscriptionStatus::Suspended, $this->subscriptionOf($tenantId)->status);
    }

    public function test_other_subscriptions_cannot_be_cancelled_by_the_tenant(): void
    {
        foreach ([[SubscriptionStatus::Active, BillingMode::Comped], [SubscriptionStatus::Suspended, BillingMode::Paid], [SubscriptionStatus::PastDue, BillingMode::Paid], [SubscriptionStatus::Canceled, BillingMode::Paid]] as [$status, $mode]) {
            [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, 'Store '.$status->value.$mode->value);
            $this->actAsTenant($tenantId);
            $this->createSubscription($tenantId, $status, $mode, 'starter');

            $this->actingAs($owner)->post('/app/billing/cancellation')
                ->assertSessionHasErrors(['cancellation' => __('billing::changes.errors.not_cancelable')]);

            $this->assertNull($this->scheduledChange($tenantId));
        }
    }

    public function test_only_the_owner_can_manage_the_subscription(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $state = $this->fake()->createSubscription($subscription->public_id, 'starter');
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create(['subscription_id' => $subscription->id, 'provider' => 'fake', 'provider_subscription_ref' => $state->ref, 'livemode' => false, 'provider_status' => 'active']));

        $this->actingAs($manager)->post('/app/billing/cancellation')->assertForbidden();
        $this->actingAs($manager)->delete('/app/billing/cancellation')->assertForbidden();
        $this->actingAs($manager)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])->assertForbidden();
        $this->actingAs($manager)->post('/app/billing/portal')->assertForbidden();
        $this->actingAs($manager)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page
            ->where('cancellation.can_cancel', false)
            ->where('can_change_plan', false)
            ->where('can_portal', false));
    }

    public function test_every_upgrade_attempt_gets_its_own_idempotency_key_so_a_declined_card_is_not_replayed(): void
    {
        [$tenantId, $owner] = $this->paidTenant('starter');
        $this->fake()->failChanges();

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])->assertSessionHasErrors('change');
        $this->fake()->failChanges(false);
        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])->assertRedirect(route('billing.overview'));

        $keys = $this->fake()->changeAttemptKeys();
        $this->assertCount(2, $keys);
        $this->assertNotSame($keys[0], $keys[1]);
        $this->assertStringStartsWith('billing:change:', $keys[0]);
        $this->assertSame('business', $this->subscriptionOf($tenantId)->plan_slug);
    }

    public function test_a_card_that_needs_authentication_gets_an_understandable_message_and_the_plan_stays(): void
    {
        [$tenantId, $owner] = $this->paidTenant('starter');
        $this->fake()->failChanges(true, ProviderRequestFailed::status(402, 'card_declined'));

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.payment_action_required')]);

        $this->assertSame('starter', $this->subscriptionOf($tenantId)->plan_slug);

        $this->fake()->failChanges(true, ProviderRequestFailed::unreachable());
        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.provider_error')]);
    }

    public function test_an_upgrade_switches_the_plan_at_the_provider_and_the_entitlements_follow(): void
    {
        [$tenantId, $owner, $state] = $this->paidTenant('starter');

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])->assertRedirect(route('billing.overview'));

        $calls = $this->fake()->changeCalls();
        $this->assertCount(1, $calls);
        $this->assertSame('business', $calls[0]->planSlug);
        $this->assertSame(BillingCycle::Monthly, $calls[0]->cycle);
        $this->assertSame('HUF', $calls[0]->currency);
        $this->assertGreaterThan(5990, $calls[0]->amountMinor);
        $this->assertSame('business', $this->fake()->retrieveSubscription($state->ref)?->planSlug);
        $this->assertSame('business', $this->subscriptionOf($tenantId)->plan_slug);
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('business', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.subscription.plan_changed')->count());
    }

    public function test_switching_from_monthly_to_yearly_on_the_same_plan_is_an_upgrade(): void
    {
        [$tenantId, $owner] = $this->paidTenant('starter', BillingCycle::Monthly);

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'starter', 'cycle' => 'yearly'])->assertRedirect(route('billing.overview'));

        $this->assertSame(BillingCycle::Yearly, $this->fake()->changeCalls()[0]->cycle);
        $this->assertSame('starter', $this->subscriptionOf($tenantId)->plan_slug);
    }

    public function test_downgrades_and_no_ops_are_refused_without_touching_the_provider(): void
    {
        [$tenantId, $owner] = $this->paidTenant('business', BillingCycle::Yearly);

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'starter', 'cycle' => 'yearly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.downgrade_unavailable')]);
        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.downgrade_unavailable')]);
        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'yearly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.no_change')]);

        $this->assertSame([], $this->fake()->changeCalls());
        $this->assertSame('business', $this->subscriptionOf($tenantId)->plan_slug);
    }

    public function test_a_plan_change_is_refused_when_the_payment_is_overdue_or_a_cancellation_is_scheduled(): void
    {
        [, $overdueOwner] = $this->paidTenant('starter', BillingCycle::Monthly, SubscriptionStatus::PastDue);

        $this->actingAs($overdueOwner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.payment_due')]);

        [, $owner] = $this->paidTenant('starter');
        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.unavailable')]);
        $this->assertSame([], $this->fake()->changeCalls());
    }

    public function test_a_provider_failure_during_an_upgrade_changes_nothing_locally(): void
    {
        [$tenantId, $owner] = $this->paidTenant('starter');
        $this->fake()->failChanges();

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.provider_error')]);

        $this->assertSame('starter', $this->subscriptionOf($tenantId)->plan_slug);
    }

    public function test_the_portal_redirects_to_the_provider_page_for_a_paid_subscriber_only(): void
    {
        [, $owner, $state] = $this->paidTenant();

        $this->actingAs($owner)->post('/app/billing/portal')->assertRedirectContains('https://portal.fake.test/'.$state->ref);

        [$trialTenant, $trialOwner] = $this->tenantWithMember(SystemRole::Owner, 'Trial Store');
        $this->actAsTenant($trialTenant);
        $this->createSubscription($trialTenant, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');

        $this->actingAs($trialOwner)->post('/app/billing/portal')->assertSessionHasErrors(['portal' => __('billing::changes.errors.unavailable')]);
    }

    public function test_a_cancellation_requested_at_the_provider_appears_locally_and_can_be_cleared_there(): void
    {
        [$tenantId, , $state] = $this->paidTenant();

        $this->fake()->setCancelFlag($state->ref, true);
        $this->postWebhook($this->webhookEvent('evt_flag_on', 'subscription_updated', $state->ref))->assertOk();

        $change = $this->scheduledChange($tenantId);
        $this->assertNotNull($change);
        $this->assertSame('provider', $change->source);
        $this->assertNull($change->requested_by);

        $this->fake()->setCancelFlag($state->ref, false);
        $this->postWebhook($this->webhookEvent('evt_flag_off', 'subscription_updated', $state->ref))->assertOk();

        $this->assertNull($this->scheduledChange($tenantId));
        $this->assertSame(SubscriptionChange::WITHDRAWN, SubscriptionChange::withoutTenantScope()->sole()->status);
    }

    public function test_a_plan_changed_at_the_provider_is_followed_locally(): void
    {
        [$tenantId, , $state] = $this->paidTenant('starter');

        $this->fake()->setPlan($state->ref, 'business');
        $this->postWebhook($this->webhookEvent('evt_plan', 'subscription_updated', $state->ref))->assertOk();

        $this->assertSame('business', $this->subscriptionOf($tenantId)->plan_slug);
    }

    public function test_a_tenant_only_sees_its_own_changes_and_the_purger_removes_them(): void
    {
        [$tenantA, $ownerA] = $this->paidTenant();
        [$tenantB] = $this->tenantWithMember(SystemRole::Owner, 'Store B');
        $this->actingAs($ownerA)->post('/app/billing/cancellation')->assertRedirect();

        $this->app->make(ManagesTenantContext::class)->runAs($tenantB, function (): void {
            $this->assertSame(0, SubscriptionChange::query()->count());
        });
        $this->assertSame(1, SubscriptionChange::withoutTenantScope()->where('tenant_id', $tenantA)->count());

        $this->app->make(BillingDataPurger::class)->purge($tenantA);

        $this->assertSame(0, SubscriptionChange::withoutTenantScope()->count());
    }

    public function test_a_payment_recovery_webhook_also_syncs_the_plan_and_the_cancel_flag(): void
    {
        [$tenantId, , $state] = $this->paidTenant('starter', BillingCycle::Monthly, SubscriptionStatus::PastDue);

        $this->fake()->setPlan($state->ref, 'business');
        $this->fake()->setCancelFlag($state->ref, true);
        $this->postWebhook($this->webhookEvent('evt_recover', 'subscription_updated', $state->ref))->assertOk();

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('business', $subscription->plan_slug);
        $this->assertNotNull($this->scheduledChange($tenantId));
    }

    public function test_an_upgrade_is_refused_while_the_provider_has_a_cancellation_pending(): void
    {
        [$tenantId, $owner, $state] = $this->paidTenant('starter');
        $this->fake()->setCancelFlag($state->ref, true);

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])
            ->assertSessionHasErrors(['change' => __('billing::changes.errors.cancellation_pending')]);

        $this->assertSame([], $this->fake()->changeCalls());
        $this->assertSame('starter', $this->subscriptionOf($tenantId)->plan_slug);
    }

    public function test_activating_a_paid_subscription_closes_a_scheduled_trial_cancellation(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');
        $subscription->forceFill(['trial_ends_at' => CarbonImmutable::now()->addDays(5)])->save();
        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();
        $this->assertNotNull($this->scheduledChange($tenantId));

        $this->app->make(SubscriptionManager::class)->activatePaid($tenantId, 'business', 'provider:fake');

        $this->assertNull($this->scheduledChange($tenantId));
        $this->assertSame(SubscriptionChange::WITHDRAWN, SubscriptionChange::withoutTenantScope()->sole()->status);
        $this->actingAs($owner)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page
            ->where('cancellation.scheduled', false));
    }

    public function test_a_provider_failure_while_withdrawing_keeps_the_cancellation_scheduled(): void
    {
        [$tenantId, $owner] = $this->paidTenant();
        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();
        $this->fake()->failChanges();

        $this->actingAs($owner)->delete('/app/billing/cancellation')
            ->assertSessionHasErrors(['cancellation' => __('billing::changes.errors.provider_error')]);

        $this->assertNotNull($this->scheduledChange($tenantId));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'billing.cancellation.withdrawn')->count());
    }

    public function test_the_change_and_portal_routes_are_closed_without_the_checkout_flag_while_cancellation_stays_available(): void
    {
        [$tenantId, $owner] = $this->paidTenant();
        $this->disableFeature('billing.checkout');

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])->assertNotFound();
        $this->actingAs($owner)->post('/app/billing/portal')->assertNotFound();
        $this->assertSame([], $this->fake()->changeCalls());

        $this->actingAs($owner)->post('/app/billing/cancellation')->assertRedirect();
        $this->assertNotNull($this->scheduledChange($tenantId));
    }
}
