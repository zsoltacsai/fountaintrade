<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\CouponRedemption;
use FountainTrade\Billing\Contracts\CouponRejected;
use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\ProviderCancellationFailed;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Coupons\FriendRegistrationSwitch;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Privacy\BillingTenantData;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProviderTerminationTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
        $this->enableFeature('billing.coupons');
    }

    /**
     * @return array{0: int, 1: ProviderSubscriptionState}
     */
    private function linkedTenant(SubscriptionStatus $status = SubscriptionStatus::Active, BillingMode $mode = BillingMode::Paid, bool $livemode = false): array
    {
        $tenantId = $this->createTenant();
        $subscription = $this->createSubscription($tenantId, $status, $mode, 'starter', $mode === BillingMode::Comped ? CarbonImmutable::now()->addMonth() : null);
        $state = $this->fake()->createSubscription($subscription->public_id, 'starter', CarbonImmutable::now()->addDays(20), $livemode, 5990, 'HUF', 'monthly');
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => $state->ref,
            'livemode' => $livemode,
            'provider_status' => 'active',
            'current_period_end' => CarbonImmutable::now()->addDays(20),
        ]));

        return [$tenantId, $state];
    }

    private function linkStatus(int $tenantId): string
    {
        return (string) ProviderSubscription::withoutTenantScope()->where('tenant_id', $tenantId)->value('provider_status');
    }

    public function test_an_administrator_cancelling_a_paid_subscription_stops_the_provider_billing_first(): void
    {
        [$tenantId, $state] = $this->linkedTenant();

        $this->actingAs($this->platformAdmin())
            ->post('/admin/billing/tenants/'.$tenantId.'/cancel', ['reason' => 'Contract ended'])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-subscription-canceled');

        $this->assertSame([['ref' => $state->ref, 'key' => 'billing:cancel_now:'.$state->ref]], $this->fake()->cancelNowCalls());
        $this->assertSame(ProviderSubscriptionStatus::Canceled, $this->fake()->retrieveSubscription($state->ref)?->status);
        $this->assertSame('canceled', $this->linkStatus($tenantId));
        $this->assertSame(SubscriptionStatus::Canceled, $this->subscriptionOf($tenantId)->status);
    }

    public function test_a_provider_failure_keeps_the_subscription_untouched_and_shows_an_error(): void
    {
        [$tenantId, $state] = $this->linkedTenant();
        $this->fake()->failChanges();

        $this->actingAs($this->platformAdmin())
            ->from('/admin/billing/tenants/'.$tenantId)
            ->post('/admin/billing/tenants/'.$tenantId.'/cancel', ['reason' => 'Contract ended'])
            ->assertRedirect('/admin/billing/tenants/'.$tenantId)
            ->assertSessionHasErrors('subscription');

        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame('active', $this->linkStatus($tenantId));
        $this->assertSame(ProviderSubscriptionStatus::Active, $this->fake()->retrieveSubscription($state->ref)?->status);
    }

    public function test_a_comped_grant_on_a_paid_subscription_stops_the_provider_billing(): void
    {
        [$tenantId, $state] = $this->linkedTenant();

        $this->actingAs($this->platformAdmin())
            ->post('/admin/billing/tenants/'.$tenantId.'/comped', ['plan' => 'friend', 'comped_until' => now()->addMonth()->toDateString(), 'reason' => 'Pilot partner'])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-subscription-granted');

        $this->assertCount(1, $this->fake()->cancelNowCalls());
        $this->assertSame(ProviderSubscriptionStatus::Canceled, $this->fake()->retrieveSubscription($state->ref)?->status);
        $this->assertSame(BillingMode::Comped, $this->subscriptionOf($tenantId)->billing_mode);
    }

    public function test_a_failed_provider_cancellation_blocks_the_comped_grant(): void
    {
        [$tenantId] = $this->linkedTenant();
        $this->fake()->failChanges();

        $this->actingAs($this->platformAdmin())
            ->from('/admin/billing/tenants/'.$tenantId)
            ->post('/admin/billing/tenants/'.$tenantId.'/comped', ['plan' => 'friend', 'comped_until' => now()->addMonth()->toDateString(), 'reason' => 'Pilot partner'])
            ->assertSessionHasErrors('subscription');

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(BillingMode::Paid, $subscription->billing_mode);
        $this->assertSame('starter', $subscription->plan_slug);
    }

    public function test_redeeming_a_friend_code_on_a_paid_subscription_stops_the_provider_billing(): void
    {
        $this->app->make(FriendRegistrationSwitch::class)->set(true, 1, 'Test');
        [$tenantId, $state] = $this->linkedTenant();
        [, $user] = $this->tenantWithMember();

        $data = $this->app->make(CouponRedemption::class)->redeem($tenantId, $this->issueCode('friend', 6), $user->id);

        $this->assertSame(BillingMode::Comped, $data->billingMode);
        $this->assertSame(ProviderSubscriptionStatus::Canceled, $this->fake()->retrieveSubscription($state->ref)?->status);
    }

    public function test_a_failed_provider_cancellation_rejects_the_code_and_keeps_it_usable(): void
    {
        $this->app->make(FriendRegistrationSwitch::class)->set(true, 1, 'Test');
        [$tenantId] = $this->linkedTenant();
        [, $user] = $this->tenantWithMember();
        $code = $this->issueCode('friend', 6);
        $this->fake()->failChanges();

        try {
            $this->app->make(CouponRedemption::class)->redeem($tenantId, $code, $user->id);
            $this->fail('The redemption must fail while the provider cannot be stopped.');
        } catch (CouponRejected) {
            $this->assertSame(BillingMode::Paid, $this->subscriptionOf($tenantId)->billing_mode);
        }

        $this->fake()->failChanges(false);
        $this->assertTrue($this->app->make(CouponRedemption::class)->check($tenantId, $code));
    }

    public function test_a_lost_cancel_response_changes_nothing_locally_and_the_retry_converges(): void
    {
        [$tenantId, $state] = $this->linkedTenant();
        $this->fake()->loseNextCancelResponse();
        $admin = $this->platformAdmin();

        $this->actingAs($admin)
            ->from('/admin/billing/tenants/'.$tenantId)
            ->post('/admin/billing/tenants/'.$tenantId.'/cancel', ['reason' => 'Contract ended'])
            ->assertSessionHasErrors('subscription');

        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame(ProviderSubscriptionStatus::Canceled, $this->fake()->retrieveSubscription($state->ref)?->status);
        $this->assertSame('active', $this->linkStatus($tenantId));

        $this->actingAs($admin)
            ->post('/admin/billing/tenants/'.$tenantId.'/cancel', ['reason' => 'Contract ended'])
            ->assertSessionHas('status', 'billing-subscription-canceled');

        $this->assertSame(SubscriptionStatus::Canceled, $this->subscriptionOf($tenantId)->status);
        $this->assertSame('canceled', $this->linkStatus($tenantId));
    }

    public function test_a_provider_cancellation_that_arrives_after_a_comped_grant_cannot_cancel_it(): void
    {
        [$tenantId] = $this->linkedTenant(SubscriptionStatus::Active, BillingMode::Comped);

        try {
            $this->app->make(SubscriptionManager::class)->cancelFromProvider($tenantId, 'provider:fake');
            $this->fail('A provider cancellation must not touch a comped grant.');
        } catch (InvalidSubscriptionTransition) {
            $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
            $this->assertSame(BillingMode::Comped, $this->subscriptionOf($tenantId)->billing_mode);
        }
    }

    public function test_a_provider_that_stopped_before_the_grant_still_lets_the_grant_through(): void
    {
        [$tenantId, $state] = $this->linkedTenant();
        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Canceled);

        $this->actingAs($this->platformAdmin())
            ->post('/admin/billing/tenants/'.$tenantId.'/comped', ['plan' => 'friend', 'comped_until' => now()->addMonth()->toDateString(), 'reason' => 'Pilot partner'])
            ->assertSessionHas('status', 'billing-subscription-granted');

        $this->assertSame(BillingMode::Comped, $this->subscriptionOf($tenantId)->billing_mode);
        $this->assertSame('canceled', $this->linkStatus($tenantId));
    }

    public function test_the_billing_eraser_is_registered_and_cancels_every_live_provider_subscription_of_the_tenant(): void
    {
        [$tenantId, $state] = $this->linkedTenant(SubscriptionStatus::Canceled);

        $this->assertContainsOnlyInstancesOf(TenantDataEraser::class, iterator_to_array($this->app->tagged(TenantDataEraser::ERASER_TAG)));
        $this->assertNotEmpty(array_filter(iterator_to_array($this->app->tagged(TenantDataEraser::ERASER_TAG)), static fn (TenantDataEraser $eraser): bool => $eraser instanceof BillingTenantData));

        $outcome = $this->app->make(BillingTenantData::class)->eraseTenant($tenantId);

        $this->assertSame('billing', $outcome->source);
        $this->assertSame(1, $outcome->deleted);
        $this->assertSame(ProviderSubscriptionStatus::Canceled, $this->fake()->retrieveSubscription($state->ref)?->status);
        $this->assertSame('canceled', $this->linkStatus($tenantId));
        $this->assertSame(0, $this->app->make(BillingTenantData::class)->eraseTenant($tenantId)->deleted);
    }

    public function test_the_eraser_throws_when_the_provider_cannot_be_stopped_so_the_deletion_does_not_proceed(): void
    {
        [$tenantId, $state] = $this->linkedTenant(SubscriptionStatus::Canceled);
        $this->fake()->failChanges();

        try {
            $this->app->make(BillingTenantData::class)->eraseTenant($tenantId);
            $this->fail('The eraser must raise when the provider subscription survives.');
        } catch (ProviderCancellationFailed $exception) {
            $this->assertSame('provider_error', $exception->reason);
        }

        $this->assertSame('active', $this->linkStatus($tenantId));
        $this->assertSame(ProviderSubscriptionStatus::Active, $this->fake()->retrieveSubscription($state->ref)?->status);
    }

    public function test_a_live_link_is_never_closed_by_a_test_mode_provider(): void
    {
        [$tenantId] = $this->linkedTenant(SubscriptionStatus::Canceled, BillingMode::Paid, true);

        try {
            $this->app->make(BillingTenantData::class)->eraseTenant($tenantId);
            $this->fail('A live subscription cannot be cancelled with test credentials.');
        } catch (ProviderCancellationFailed $exception) {
            $this->assertSame('mode_mismatch', $exception->reason);
        }

        $this->assertSame([], $this->fake()->cancelNowCalls());
        $this->assertSame('active', $this->linkStatus($tenantId));
    }

    public function test_a_provider_state_billing_a_comped_tenant_is_cancelled_by_the_safety_net(): void
    {
        [$tenantId, $state] = $this->linkedTenant(SubscriptionStatus::Active, BillingMode::Comped);

        $this->postWebhook($this->webhookEvent('evt_orphan', 'invoice_paid', $state->ref))->assertOk();

        $this->assertCount(1, $this->fake()->cancelNowCalls());
        $this->assertSame('canceled', $this->linkStatus($tenantId));
        $this->assertSame(BillingMode::Comped, $this->subscriptionOf($tenantId)->billing_mode);
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $event = WebhookEvent::query()->where('provider_event_id', 'evt_orphan')->sole();
        $this->assertSame(WebhookEvent::PROCESSED, $event->status);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.payment.orphan_canceled')->count());
    }

    public function test_a_paid_charge_after_a_local_cancellation_is_cancelled_by_the_safety_net(): void
    {
        [$tenantId, $state] = $this->linkedTenant(SubscriptionStatus::Canceled);

        $this->postWebhook($this->webhookEvent('evt_late_invoice', 'invoice_paid', $state->ref))->assertOk();

        $this->assertCount(1, $this->fake()->cancelNowCalls());
        $this->assertSame(SubscriptionStatus::Canceled, $this->subscriptionOf($tenantId)->status);
    }

    public function test_the_safety_net_failure_leaves_the_event_for_a_retry(): void
    {
        [, $state] = $this->linkedTenant(SubscriptionStatus::Active, BillingMode::Comped);
        $this->fake()->failChanges();

        $this->postWebhook($this->webhookEvent('evt_orphan_fail', 'invoice_paid', $state->ref));

        $event = WebhookEvent::query()->where('provider_event_id', 'evt_orphan_fail')->sole();
        $this->assertNotSame(WebhookEvent::PROCESSED, $event->status);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'billing.payment.orphan_canceled')->count());
    }

    public function test_a_provider_cancellation_does_not_cancel_a_comped_grant(): void
    {
        [$tenantId, $state] = $this->linkedTenant(SubscriptionStatus::Active, BillingMode::Comped);
        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Canceled);

        $this->postWebhook($this->webhookEvent('evt_deleted', 'subscription_canceled', $state->ref))->assertOk();

        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->sole();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(BillingMode::Comped, $subscription->billing_mode);
        $this->assertSame([], $this->fake()->cancelNowCalls());
    }
}
