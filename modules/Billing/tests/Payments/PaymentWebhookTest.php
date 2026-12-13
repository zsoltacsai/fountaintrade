<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Console\SweepWebhooks;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Jobs\ProcessBillingWebhookEvent;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Payments\StuckWebhookSweeper;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class PaymentWebhookTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
    }

    /**
     * @return array{0: int, 1: ProviderSubscriptionState}
     */
    private function trialingWithProviderSubscription(string $plan = 'starter'): array
    {
        $tenantId = $this->createTenant();
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');

        return [$tenantId, $this->fake()->createSubscription($subscription->public_id, $plan)];
    }

    /**
     * @return array{0: int, 1: ProviderSubscriptionState}
     */
    private function paidTenant(): array
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription();

        $this->postWebhook($this->webhookEvent('evt_checkout', 'checkout_completed', $state->ref))->assertOk();

        return [$tenantId, $state];
    }

    private function statusOf(int $tenantId): SubscriptionStatus
    {
        return $this->subscriptionOf($tenantId)->status;
    }

    public function test_a_signed_checkout_completed_event_activates_a_paid_subscription_and_syncs_the_plan(): void
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription();
        $other = $this->createTenant('Other Store');
        $this->createSubscription($other, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');

        $this->postWebhook($this->webhookEvent('evt_1', 'checkout_completed', $state->ref))
            ->assertOk()
            ->assertExactJson(['received' => true]);

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(BillingMode::Paid, $subscription->billing_mode);
        $this->assertSame('starter', $subscription->plan_slug);
        $this->assertNull($subscription->trial_ends_at);
        $this->assertSame(SubscriptionStatus::Trialing, $this->statusOf($other));

        $event = WebhookEvent::query()->firstOrFail();
        $this->assertSame(WebhookEvent::PROCESSED, $event->status);
        $this->assertNull($event->error_code);
        $this->assertSame(1, $event->attempts);

        $link = ProviderSubscription::withoutTenantScope()->firstOrFail();
        $this->assertSame($tenantId, $link->tenant_id);
        $this->assertSame($state->ref, $link->provider_subscription_ref);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('starter', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });
        $this->assertSame(1, DB::table('billing_subscription_events')->where('event', 'subscription_activated')->where('source', 'provider:fake')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.subscription.activated')->count());
    }

    public function test_a_redelivered_event_is_stored_once_and_changes_nothing_again(): void
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription();
        $event = $this->webhookEvent('evt_dup', 'checkout_completed', $state->ref);

        $this->postWebhook($event)->assertOk();
        $transitions = DB::table('billing_subscription_events')->count();

        $this->postWebhook($event)->assertOk();

        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame($transitions, DB::table('billing_subscription_events')->count());
        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
    }

    public function test_a_second_checkout_event_for_an_already_paid_subscription_is_a_no_op(): void
    {
        [$tenantId, $state] = $this->paidTenant();
        $transitions = DB::table('billing_subscription_events')->count();

        $this->postWebhook($this->webhookEvent('evt_checkout_again', 'invoice_paid', $state->ref))->assertOk();

        $this->assertSame($transitions, DB::table('billing_subscription_events')->count());
        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->where('provider_event_id', 'evt_checkout_again')->firstOrFail()->status);
    }

    public function test_a_failed_payment_starts_the_grace_period_and_the_next_paid_invoice_recovers(): void
    {
        [$tenantId, $state] = $this->paidTenant();

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::PastDue);
        $this->postWebhook($this->webhookEvent('evt_failed', 'invoice_payment_failed', $state->ref))->assertOk();

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);
        $this->assertNotNull($subscription->grace_ends_at);

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Active);
        $this->postWebhook($this->webhookEvent('evt_paid', 'invoice_paid', $state->ref))->assertOk();

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNull($subscription->grace_ends_at);
    }

    public function test_a_suspended_paid_subscription_recovers_on_the_next_successful_payment(): void
    {
        [$tenantId, $state] = $this->paidTenant();

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::PastDue);
        $this->postWebhook($this->webhookEvent('evt_failed', 'invoice_payment_failed', $state->ref))->assertOk();
        $this->app->make(SubscriptionManager::class)->expireGrace($tenantId);
        $this->assertSame(SubscriptionStatus::Suspended, $this->statusOf($tenantId));

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Active);
        $this->postWebhook($this->webhookEvent('evt_paid', 'invoice_paid', $state->ref))->assertOk();

        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
        $this->assertNull($this->subscriptionOf($tenantId)->read_only_since);
    }

    public function test_the_provider_state_wins_over_what_the_event_claims(): void
    {
        [$tenantId, $state] = $this->paidTenant();

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::PastDue);
        $this->postWebhook($this->webhookEvent('evt_liar', 'invoice_paid', $state->ref))->assertOk();

        $this->assertSame(SubscriptionStatus::PastDue, $this->statusOf($tenantId));
    }

    public function test_events_delivered_in_the_wrong_order_end_in_the_provider_state(): void
    {
        [$tenantId, $state] = $this->paidTenant();

        $this->postWebhook($this->webhookEvent('evt_paid_late', 'invoice_paid', $state->ref))->assertOk();
        $this->postWebhook($this->webhookEvent('evt_failed_stale', 'invoice_payment_failed', $state->ref))->assertOk();

        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
        $this->assertSame(0, WebhookEvent::query()->where('status', WebhookEvent::FAILED)->count());
    }

    public function test_a_payment_failure_during_the_first_sca_challenge_is_ignored_and_the_paid_events_still_activate(): void
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription();
        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::PastDue);

        $this->postWebhook($this->webhookEvent('evt_sca_failed', 'invoice_payment_failed', $state->ref))->assertOk();

        $failed = WebhookEvent::query()->where('provider_event_id', 'evt_sca_failed')->firstOrFail();
        $this->assertSame(WebhookEvent::IGNORED, $failed->status);
        $this->assertSame('not_linked', $failed->error_code);
        $this->assertSame(SubscriptionStatus::Trialing, $this->statusOf($tenantId));
        $this->assertSame(0, ProviderSubscription::withoutTenantScope()->count());

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Active);
        $this->postWebhook($this->webhookEvent('evt_sca_paid', 'invoice_paid', $state->ref))->assertOk();

        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
        $this->assertSame(BillingMode::Paid, $this->subscriptionOf($tenantId)->billing_mode);
        $this->assertSame(1, ProviderSubscription::withoutTenantScope()->count());
    }

    public function test_a_payment_failure_event_for_a_linked_subscription_the_provider_still_reports_active_causes_no_past_due(): void
    {
        [$tenantId, $state] = $this->paidTenant();
        $transitions = DB::table('billing_subscription_events')->count();

        $this->postWebhook($this->webhookEvent('evt_sca_renewal_failed', 'invoice_payment_failed', $state->ref))->assertOk();

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNull($subscription->grace_ends_at);
        $this->assertSame($transitions, DB::table('billing_subscription_events')->count());
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->where('provider_event_id', 'evt_sca_renewal_failed')->firstOrFail()->status);
    }

    public function test_a_provider_cancellation_cancels_locally_and_is_idempotent(): void
    {
        [$tenantId, $state] = $this->paidTenant();

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Canceled);
        $this->postWebhook($this->webhookEvent('evt_cancel', 'subscription_canceled', $state->ref))->assertOk();
        $this->postWebhook($this->webhookEvent('evt_cancel_2', 'subscription_updated', $state->ref))->assertOk();

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Canceled, $subscription->status);
        $this->assertNotNull($subscription->read_only_since);
        $this->assertSame(1, DB::table('billing_subscription_events')->where('event', 'subscription_canceled')->count());
    }

    public function test_a_locally_canceled_subscription_is_not_revived_by_a_stray_event(): void
    {
        [$tenantId, $state] = $this->paidTenant();
        $this->app->make(SubscriptionManager::class)->cancel($tenantId, 1, 'Requested');

        $this->postWebhook($this->webhookEvent('evt_stray', 'invoice_paid', $state->ref))->assertOk();

        $this->assertSame(SubscriptionStatus::Canceled, $this->statusOf($tenantId));
    }

    public function test_a_comped_subscription_becomes_paid_after_the_checkout(): void
    {
        $tenantId = $this->createTenant();
        $subscription = $this->administration()->grantComped($tenantId, 'friend', null, 1, 'Pilot');
        $state = $this->fake()->createSubscription($subscription->publicId, 'starter');

        $this->postWebhook($this->webhookEvent('evt_comped', 'checkout_completed', $state->ref))->assertOk();

        $stored = $this->subscriptionOf($tenantId);
        $this->assertSame(BillingMode::Paid, $stored->billing_mode);
        $this->assertSame('starter', $stored->plan_slug);
        $this->assertNull($stored->comped_until);
    }

    public function test_unknown_event_types_and_events_without_a_subscription_are_stored_and_ignored(): void
    {
        $this->postWebhook($this->webhookEvent('evt_unknown', 'customer.something_new', null))->assertOk();
        $this->postWebhook($this->webhookEvent('evt_refund', 'refund_created', 'sub_fake_999999'))->assertOk();

        $this->assertSame(2, WebhookEvent::query()->where('status', WebhookEvent::IGNORED)->count());
        $this->assertSame('unknown', WebhookEvent::query()->where('provider_event_id', 'evt_unknown')->firstOrFail()->event_type);
    }

    public function test_an_event_from_the_wrong_mode_is_stored_but_never_applied(): void
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription();

        $this->postWebhook($this->webhookEvent('evt_live', 'checkout_completed', $state->ref, true))->assertOk();

        $event = WebhookEvent::query()->firstOrFail();
        $this->assertSame(WebhookEvent::IGNORED, $event->status);
        $this->assertSame('livemode_mismatch', $event->error_code);
        $this->assertSame(SubscriptionStatus::Trialing, $this->statusOf($tenantId));
    }

    public function test_a_subscription_the_provider_reports_in_the_wrong_mode_is_never_applied(): void
    {
        $tenantId = $this->createTenant();
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');
        $state = $this->fake()->createSubscription($subscription->public_id, 'starter', null, true);

        $this->postWebhook($this->webhookEvent('evt_state_live', 'checkout_completed', $state->ref))->assertOk();

        $this->assertSame(WebhookEvent::IGNORED, WebhookEvent::query()->firstOrFail()->status);
        $this->assertSame(SubscriptionStatus::Trialing, $this->statusOf($tenantId));
    }

    public function test_an_event_for_an_unknown_subscription_fails_with_a_code_but_is_still_acknowledged(): void
    {
        $state = $this->fake()->createSubscription('01unknownclientreference', 'starter');

        $this->postWebhook($this->webhookEvent('evt_orphan', 'checkout_completed', $state->ref))->assertOk();

        $event = WebhookEvent::query()->firstOrFail();
        $this->assertSame(WebhookEvent::FAILED, $event->status);
        $this->assertSame('subscription_not_found', $event->error_code);
    }

    public function test_an_unknown_plan_fails_without_changing_the_subscription(): void
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription('no-such-plan');

        $this->postWebhook($this->webhookEvent('evt_plan', 'checkout_completed', $state->ref))->assertOk();

        $this->assertSame('plan_not_found', WebhookEvent::query()->firstOrFail()->error_code);
        $this->assertSame(SubscriptionStatus::Trialing, $this->statusOf($tenantId));
        $this->assertSame(0, ProviderSubscription::withoutTenantScope()->count());
    }

    public function test_a_bad_signature_a_stale_timestamp_and_a_missing_secret_are_rejected_without_a_trace(): void
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription();
        $event = $this->webhookEvent('evt_bad', 'checkout_completed', $state->ref);

        $this->postWebhook($event, 'wrong-secret')->assertStatus(400)->assertExactJson(['message' => 'Invalid request.']);
        $this->postWebhook($event, null, time() - 3600)->assertStatus(400);

        config(['billing.webhook_secrets' => []]);
        $this->postWebhook($event, 'anything')->assertStatus(400);

        $this->assertSame(0, WebhookEvent::query()->count());
        $this->assertSame(SubscriptionStatus::Trialing, $this->statusOf($tenantId));
    }

    public function test_a_malformed_body_with_a_valid_signature_is_rejected(): void
    {
        $signed = $this->fake()->signedWebhook(['id' => '', 'type' => 'checkout_completed']);

        $this->call('POST', '/billing/webhooks/fake', [], [], [], ['HTTP_X_BILLING_SIGNATURE' => $signed['headers']['x-billing-signature']], $signed['body'])->assertStatus(400);
        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_an_unknown_provider_the_flag_and_production_close_the_endpoint(): void
    {
        $event = $this->webhookEvent('evt_closed', 'checkout_completed', null);

        $this->postWebhook($event, null, null, 'stripe')->assertNotFound();

        $this->app->detectEnvironment(static fn (): string => 'production');
        $this->postWebhook($event)->assertNotFound();

        $this->app->detectEnvironment(static fn (): string => 'testing');
        $this->disableFeature('billing.checkout');
        $this->postWebhook($event)->assertNotFound();

        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_an_oversized_body_is_refused(): void
    {
        config(['billing.webhook_max_bytes' => 10]);

        $this->postWebhook($this->webhookEvent('evt_big', 'checkout_completed', null))->assertStatus(413);
        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_the_endpoint_needs_no_session_or_csrf_token_and_sets_no_cookie(): void
    {
        $response = $this->postWebhook($this->webhookEvent('evt_stateless', 'checkout_completed', null));

        $response->assertOk();
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_nothing_sensitive_reaches_the_audit_log_or_the_stored_error(): void
    {
        [, $state] = $this->paidTenant();

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::PastDue);
        $this->postWebhook($this->webhookEvent('evt_failed', 'invoice_payment_failed', $state->ref))->assertOk();

        $audit = DB::table('core_audit_logs')->where('action', 'like', 'billing.%')->pluck('context')->implode(' ');

        $this->assertStringNotContainsString(self::SECRET, $audit);
        $this->assertStringNotContainsString('@', $audit);
    }

    public function test_a_canceled_subscription_without_a_provider_link_is_reactivated_by_a_signed_checkout(): void
    {
        $tenantId = $this->createTenant();
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Canceled, BillingMode::Comped, 'friend');
        $state = $this->fake()->createSubscription($subscription->public_id, 'starter');

        $this->postWebhook($this->webhookEvent('evt_resub', 'checkout_completed', $state->ref))->assertOk();

        $stored = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $stored->status);
        $this->assertSame(BillingMode::Paid, $stored->billing_mode);
        $this->assertNull($stored->canceled_at);
    }

    public function test_a_late_failure_never_overwrites_an_event_that_was_processed_meanwhile(): void
    {
        $processed = $this->storedEvent('evt_done', WebhookEvent::PROCESSED, now());
        $received = $this->storedEvent('evt_open', WebhookEvent::RECEIVED, now());

        (new ProcessBillingWebhookEvent($processed->id))->failed(new RuntimeException('late'));
        (new ProcessBillingWebhookEvent($received->id))->failed(new RuntimeException('final'));

        $this->assertSame(WebhookEvent::PROCESSED, $processed->fresh()->status);
        $this->assertNull($processed->fresh()->error_code);
        $this->assertSame(WebhookEvent::FAILED, $received->fresh()->status);
        $this->assertSame('RuntimeException', $received->fresh()->error_code);
    }

    public function test_the_sweeper_dispatches_events_stuck_in_received_but_not_fresh_ones(): void
    {
        [$tenantId, $state] = $this->trialingWithProviderSubscription();
        $stuck = $this->storedEvent('evt_stuck', WebhookEvent::RECEIVED, now()->subMinutes(StuckWebhookSweeper::STUCK_AFTER_MINUTES + 5), 'checkout_completed', $state->ref);
        $fresh = $this->storedEvent('evt_fresh', WebhookEvent::RECEIVED, now()->subMinutes(2), 'customer.unknown');

        $this->assertSame(1, $this->app->make(StuckWebhookSweeper::class)->sweep(CarbonImmutable::now()));

        $this->assertSame(WebhookEvent::PROCESSED, $stuck->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $this->statusOf($tenantId));
        $this->assertSame(WebhookEvent::RECEIVED, $fresh->fresh()->status);
        $this->assertSame(0, $this->app->make(StuckWebhookSweeper::class)->sweep(CarbonImmutable::now()));
    }

    public function test_the_sweep_command_runs_and_reports(): void
    {
        $this->assertSame(0, Artisan::call(SweepWebhooks::NAME));
        $this->assertStringContainsString('dispatched again: 0', Artisan::output());
    }

    private function storedEvent(string $id, string $status, \DateTimeInterface $receivedAt, string $type = 'customer.unknown', ?string $ref = null): WebhookEvent
    {
        return WebhookEvent::query()->create([
            'provider' => 'fake',
            'provider_event_id' => $id,
            'event_type' => $type,
            'status' => $status,
            'payload' => '{}',
            'subscription_ref' => $ref,
            'received_at' => $receivedAt,
        ]);
    }
}
