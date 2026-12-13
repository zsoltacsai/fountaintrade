<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\CheckoutIntent;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CheckoutHardeningTest extends TestCase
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
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return ['plan' => 'starter', 'cycle' => 'monthly', 'addons' => []];
    }

    private function latestSession(int $tenantId): CheckoutSession
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn (): CheckoutSession => CheckoutSession::query()->latest('id')->firstOrFail());
    }

    private function pendingCount(int $tenantId): int
    {
        return CheckoutSession::withoutTenantScope()->where('tenant_id', $tenantId)->where('status', CheckoutSession::PENDING)->count();
    }

    private function confirmPayment(CheckoutSession $session, string $eventId, string $type = 'checkout_completed'): void
    {
        $state = $this->fake()->completeCheckout((string) $session->provider_session_ref);

        $this->postWebhook($this->webhookEvent($eventId, $type, $state->ref))->assertOk();
    }

    /**
     * @return array<string, array{0: SubscriptionStatus, 1: BillingMode}>
     */
    public static function nonPaidSubscriptions(): array
    {
        return [
            'trialing trial' => [SubscriptionStatus::Trialing, BillingMode::Trial],
            'active comped' => [SubscriptionStatus::Active, BillingMode::Comped],
            'canceled paid' => [SubscriptionStatus::Canceled, BillingMode::Paid],
            'suspended paid' => [SubscriptionStatus::Suspended, BillingMode::Paid],
            'suspended trial' => [SubscriptionStatus::Suspended, BillingMode::Trial],
        ];
    }

    #[DataProvider('nonPaidSubscriptions')]
    public function test_a_confirmed_session_activates_the_paid_plan_next_to_any_non_paid_subscription(SubscriptionStatus $status, BillingMode $mode): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->createSubscription($tenantId, $status, $mode, 'business');

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $session = $this->latestSession($tenantId);
        $this->confirmPayment($session, 'evt_paid');

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(BillingMode::Paid, $subscription->billing_mode);
        $this->assertSame('starter', $subscription->plan_slug);
        $this->assertSame(1, DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(CheckoutSession::COMPLETED, $session->fresh()->status);
        $this->assertNull($session->fresh()->pending_tenant_id);
    }

    public function test_a_session_payment_recovers_a_past_due_paid_subscription(): void
    {
        $tenantId = $this->createTenant();
        $this->createSubscription($tenantId, SubscriptionStatus::PastDue, BillingMode::Paid, 'starter');
        $session = $this->app->make(ManagesTenantContext::class)->runAs($tenantId, fn (): CheckoutSession => $this->manualSession($tenantId));
        $redirect = $this->fake()->createCheckout(new CheckoutIntent($session->public_id, 'starter', [], BillingCycle::Monthly, 'HUF', 5990, 'https://app.test/ok', 'https://app.test/cancel', 'billing:checkout:'.$session->public_id));
        $session->forceFill(['provider_session_ref' => $redirect->providerSessionRef])->save();

        $this->confirmPayment($session, 'evt_recover');

        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame(CheckoutSession::COMPLETED, $session->fresh()->status);
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->sole()->status);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.payment.recovered')->count());
    }

    public function test_a_payment_for_an_expired_or_replaced_session_still_activates_the_subscription(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $first = $this->latestSession($tenantId);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();

        $this->assertSame(CheckoutSession::EXPIRED, $first->fresh()->status);
        $first->forceFill(['expires_at' => Carbon::now()->subDays(3)])->save();

        $this->confirmPayment($first, 'evt_late');

        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame(CheckoutSession::COMPLETED, $first->fresh()->status);
        $this->assertSame(1, $this->pendingCount($tenantId));
    }

    public function test_two_confirmations_for_the_same_session_converge_on_one_subscription(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $session = $this->latestSession($tenantId);
        $state = $this->fake()->completeCheckout((string) $session->provider_session_ref);

        $this->postWebhook($this->webhookEvent('evt_a', 'checkout_completed', $state->ref))->assertOk();
        $this->postWebhook($this->webhookEvent('evt_b', 'invoice_paid', $state->ref))->assertOk();

        $this->assertSame(1, DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, ProviderSubscription::withoutTenantScope()->count());
        $this->assertSame(2, WebhookEvent::query()->where('status', WebhookEvent::PROCESSED)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.subscription.activated')->count());
    }

    public function test_lifecycle_transitions_of_one_tenant_are_serialized_by_a_lock(): void
    {
        $tenantId = $this->createTenant();
        $lock = Cache::lock('billing:subscription:'.$tenantId, 30);
        $this->assertTrue($lock->get());
        config(['billing.lock_wait_seconds' => 1]);

        try {
            $this->app->make(SubscriptionManager::class)->activatePaid($tenantId, 'starter', 'test');
            $this->fail('A held tenant lock must block the transition.');
        } catch (LockTimeoutException) {
            $this->assertSame(0, DB::table('billing_subscriptions')->count());
        }

        $lock->release();
        $this->app->make(SubscriptionManager::class)->activatePaid($tenantId, 'starter', 'test');

        $this->assertSame(1, DB::table('billing_subscriptions')->count());
    }

    public function test_a_session_from_another_provider_or_mode_is_not_applied(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $session = $this->latestSession($tenantId);
        $session->forceFill(['provider' => 'stripe'])->save();

        $this->confirmPayment($session, 'evt_provider');

        $event = WebhookEvent::query()->sole();
        $this->assertSame(WebhookEvent::IGNORED, $event->status);
        $this->assertSame('session_mismatch', $event->error_code);
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        $session->forceFill(['provider' => 'fake', 'livemode' => true])->save();
        $this->confirmPayment($session, 'evt_mode');

        $this->assertSame(WebhookEvent::IGNORED, WebhookEvent::query()->where('provider_event_id', 'evt_mode')->sole()->status);
        $this->assertSame(0, DB::table('billing_subscriptions')->count());
        $this->assertSame(CheckoutSession::PENDING, $session->fresh()->status);
    }

    public function test_the_checkout_start_is_rate_limited(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        foreach (range(1, 10) as $attempt) {
            $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        }

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertStatus(429);
        $this->assertSame(1, $this->pendingCount($tenantId));
    }

    public function test_repeated_starts_leave_exactly_one_pending_session(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();

        $this->assertSame(2, CheckoutSession::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, $this->pendingCount($tenantId));
        $this->assertSame($this->latestSession($tenantId)->id, CheckoutSession::withoutTenantScope()->where('status', CheckoutSession::PENDING)->sole()->id);
    }

    public function test_a_second_pending_session_is_refused_by_the_database_and_reported_as_in_progress(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $armed = true;

        CheckoutSession::creating(function () use ($tenantId, $owner, &$armed): void {
            if ($armed) {
                $armed = false;
                DB::table('billing_checkout_sessions')->insert([
                    'tenant_id' => $tenantId,
                    'public_id' => strtolower((string) Str::ulid()),
                    'plan_slug' => 'starter',
                    'cycle' => 'monthly',
                    'currency' => 'HUF',
                    'amount_minor' => 5990,
                    'price_version' => 1,
                    'status' => CheckoutSession::PENDING,
                    'pending_tenant_id' => $tenantId,
                    'provider' => 'fake',
                    'created_by' => $owner->id,
                    'expires_at' => now()->addHour(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())
            ->assertSessionHasErrors(['checkout' => __('billing::checkout.errors.in_progress')]);

        $this->assertNull($this->fake()->checkoutIntent('cs_fake_000001'));
    }

    public function test_a_provider_failure_expires_the_session_and_shows_a_generic_error(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->fake()->failCheckouts();

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())
            ->assertSessionHasErrors(['checkout' => __('billing::checkout.errors.provider_error')]);

        $session = $this->latestSession($tenantId);
        $this->assertSame(CheckoutSession::EXPIRED, $session->status);
        $this->assertNull($session->pending_tenant_id);
        $this->assertNull($session->provider_session_ref);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'billing.checkout.started')->count());

        $this->fake()->failCheckouts(false);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $this->assertSame(1, $this->pendingCount($tenantId));
    }

    public function test_mismatching_credentials_close_the_checkout(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->fake()->matchCredentials(false);

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())
            ->assertSessionHasErrors(['checkout' => __('billing::checkout.errors.unavailable')]);

        $this->assertSame(0, CheckoutSession::withoutTenantScope()->count());
    }

    public function test_the_audit_entry_names_the_checkout_session_as_its_subject(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();

        $audit = DB::table('core_audit_logs')->where('action', 'billing.checkout.started')->sole();

        $this->assertSame('billing_checkout', $audit->subject_type);
        $this->assertSame($this->latestSession($tenantId)->public_id, $audit->subject_id);
    }

    private function manualSession(int $tenantId): CheckoutSession
    {
        $session = new CheckoutSession([
            'public_id' => strtolower((string) Str::ulid()),
            'plan_slug' => 'starter',
            'cycle' => 'monthly',
            'currency' => 'HUF',
            'amount_minor' => 5990,
            'price_version' => 1,
            'status' => CheckoutSession::PENDING,
            'provider' => 'fake',
            'livemode' => false,
            'created_by' => 1,
            'expires_at' => now()->addDay(),
        ]);
        $session->forceFill(['pending_tenant_id' => $tenantId])->save();

        return $session;
    }
}
