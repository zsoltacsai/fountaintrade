<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\CheckoutGate;
use FountainTrade\Billing\Payments\CheckoutIntent;
use FountainTrade\Billing\Payments\InvalidWebhook;
use FountainTrade\Billing\Payments\ProviderEventType;
use FountainTrade\Billing\Payments\ProviderMode;
use FountainTrade\Billing\Payments\ProviderMoney;
use FountainTrade\Billing\Payments\ProviderRequestFailed;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Payments\StripePaymentProvider;
use FountainTrade\Billing\Payments\WebhookSignature;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class StripePaymentProviderTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    private const string KEY = 'sk_test_dummykey0123456789';

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
        $this->seedPrices();
        config([
            'billing.payment_provider' => 'stripe',
            'billing.mode' => 'test',
            'billing.stripe.secret_key' => self::KEY,
            'billing.stripe.api_version' => null,
        ]);
    }

    private function stripe(): StripePaymentProvider
    {
        return $this->app->make(StripePaymentProvider::class);
    }

    private function gateReason(): ?string
    {
        return $this->app->make(CheckoutGate::class)->reason();
    }

    private function intent(string $currency = 'HUF', int $amount = 3990, BillingCycle $cycle = BillingCycle::Monthly): CheckoutIntent
    {
        return new CheckoutIntent('01JREF', 'start', [], $cycle, $currency, $amount, 'https://app.test/ok', 'https://app.test/cancel', 'billing:checkout:01JREF');
    }

    /**
     * @return array<string, string>
     */
    private function stripeHeaders(string $body, ?string $secret = null, ?int $timestamp = null): array
    {
        $signature = (new WebhookSignature)->sign($body, $secret ?? self::SECRET, $timestamp ?? CarbonImmutable::now()->getTimestamp());

        return [StripePaymentProvider::SIGNATURE_HEADER => $signature];
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private function stripeEvent(string $id, string $type, array $object, bool $livemode = false): array
    {
        return ['id' => $id, 'object' => 'event', 'type' => $type, 'livemode' => $livemode, 'created' => time(), 'data' => ['object' => $object]];
    }

    public function test_the_checkout_session_is_created_with_the_server_side_amount_and_an_idempotency_key(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);

        $redirect = $this->stripe()->createCheckout($this->intent());

        $this->assertSame('cs_test_1', $redirect->providerSessionRef);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_1', $redirect->url);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
                && $request->hasHeader('Idempotency-Key', 'billing:checkout:01JREF')
                && ! $request->hasHeader('Stripe-Version')
                && $data['mode'] === 'subscription'
                && $data['client_reference_id'] === '01JREF'
                && $data['line_items'][0]['price_data']['unit_amount'] === 399000
                && $data['line_items'][0]['price_data']['currency'] === 'huf'
                && $data['line_items'][0]['price_data']['recurring']['interval'] === 'month'
                && $data['subscription_data']['metadata']['client_reference'] === '01JREF'
                && $data['subscription_data']['metadata']['plan'] === 'start'
                && $data['success_url'] === 'https://app.test/ok';
        });
    }

    public function test_the_yearly_cycle_and_a_two_decimal_currency_are_passed_through(): void
    {
        config(['billing.stripe.api_version' => '2099-01-01.test']);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_2', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_2'])]);

        $this->stripe()->createCheckout($this->intent('EUR', 1990, BillingCycle::Yearly));

        Http::assertSent(fn (Request $request): bool => $request->data()['line_items'][0]['price_data']['unit_amount'] === 1990
            && $request->data()['line_items'][0]['price_data']['recurring']['interval'] === 'year'
            && $request->hasHeader('Stripe-Version', '2099-01-01.test'));
        $this->assertSame(1990, ProviderMoney::stripeAmount(1990, 'eur'));
        $this->assertSame(10000, ProviderMoney::stripeAmount(100, 'huf'));
    }

    public function test_a_provider_error_is_reported_without_the_response_body_or_the_key(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['code' => 'api_key_expired', 'message' => 'Expired API Key provided: '.self::KEY]], 401)]);

        try {
            $this->stripe()->createCheckout($this->intent());
            $this->fail('A provider error must raise ProviderRequestFailed.');
        } catch (ProviderRequestFailed $exception) {
            $this->assertSame('api_key_expired', $exception->reason);
            $this->assertSame(401, $exception->status);
            $this->assertStringNotContainsString(self::KEY, $exception->getMessage());
            $this->assertStringNotContainsString('Expired API Key', $exception->getMessage());
        }
    }

    public function test_a_connection_failure_and_a_malformed_response_raise_the_provider_exception(): void
    {
        Http::fake(['api.stripe.com/*' => Http::failedConnection()]);

        try {
            $this->stripe()->createCheckout($this->intent());
            $this->fail('A connection failure must raise ProviderRequestFailed.');
        } catch (ProviderRequestFailed $exception) {
            $this->assertSame('unreachable', $exception->reason);
        }

        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_x', 'url' => 'http://insecure.test/pay'])]);

        $this->expectException(ProviderRequestFailed::class);
        $this->stripe()->createCheckout($this->intent());
    }

    public function test_the_gate_requires_a_key_matching_the_configured_mode_and_a_webhook_secret(): void
    {
        $this->assertSame(ProviderMode::Test, $this->stripe()->mode());

        $scenarios = [
            [['billing.mode' => 'test'], null],
            [['billing.mode' => 'live'], 'mode_mismatch'],
            [['billing.mode' => 'test', 'billing.stripe.secret_key' => 'sk_live_dummykey0123456789'], 'mode_mismatch'],
            [['billing.mode' => 'live'], null],
            [['billing.mode' => 'test', 'billing.stripe.secret_key' => 'pk_test_not_a_secret_key'], 'credentials_mismatch'],
            [['billing.stripe.secret_key' => null], 'credentials_mismatch'],
            [['billing.mode' => 'test', 'billing.stripe.secret_key' => self::KEY, 'billing.webhook_secrets' => []], 'credentials_mismatch'],
        ];

        foreach ($scenarios as $index => [$config, $expected]) {
            config($config);

            $this->assertSame($expected, $this->gateReason(), 'scenario '.$index);
        }
    }

    public function test_the_stripe_signature_header_is_verified_and_the_event_is_mapped(): void
    {
        $body = json_encode($this->stripeEvent('evt_1', 'customer.subscription.updated', ['id' => 'sub_123']), JSON_THROW_ON_ERROR);

        $event = $this->stripe()->verifyWebhook($body, $this->stripeHeaders($body));

        $this->assertSame('stripe', $event->provider);
        $this->assertSame('evt_1', $event->eventId);
        $this->assertSame(ProviderEventType::SubscriptionUpdated, $event->type);
        $this->assertSame('sub_123', $event->subscriptionRef);
        $this->assertFalse($event->livemode);
    }

    public function test_event_types_and_subscription_references_cover_checkout_invoice_and_cancellation(): void
    {
        $cases = [
            ['checkout.session.completed', ['id' => 'cs_1', 'subscription' => 'sub_1'], ProviderEventType::CheckoutCompleted, 'sub_1'],
            ['invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_2'], ProviderEventType::InvoicePaid, 'sub_2'],
            ['invoice.payment_failed', ['id' => 'in_2', 'parent' => ['subscription_details' => ['subscription' => 'sub_3']]], ProviderEventType::InvoicePaymentFailed, 'sub_3'],
            ['customer.subscription.deleted', ['id' => 'sub_4'], ProviderEventType::SubscriptionCanceled, 'sub_4'],
            ['payment_intent.created', ['id' => 'pi_1'], ProviderEventType::Unknown, null],
        ];

        foreach ($cases as [$type, $object, $expected, $subscription]) {
            $body = json_encode($this->stripeEvent('evt_'.$type, $type, $object), JSON_THROW_ON_ERROR);
            $event = $this->stripe()->verifyWebhook($body, $this->stripeHeaders($body));

            $this->assertSame($expected, $event->type, $type);
            $this->assertSame($subscription, $event->subscriptionRef, $type);
        }
    }

    public function test_a_tampered_stale_or_unsigned_webhook_is_rejected(): void
    {
        $body = json_encode($this->stripeEvent('evt_1', 'invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1']), JSON_THROW_ON_ERROR);
        $valid = $this->stripeHeaders($body);

        $rejected = [
            [$body.' ', $valid],
            [$body, $this->stripeHeaders($body, 'whsec_other')],
            [$body, $this->stripeHeaders($body, null, CarbonImmutable::now()->subHour()->getTimestamp())],
            [$body, []],
            [$body, ['x-billing-signature' => $valid[StripePaymentProvider::SIGNATURE_HEADER]]],
        ];

        foreach ($rejected as $index => [$payload, $headers]) {
            try {
                $this->stripe()->verifyWebhook($payload, $headers);
                $this->fail('Webhook case '.$index.' must be rejected.');
            } catch (InvalidWebhook) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_subscription_state_is_read_back_from_stripe_and_unknown_subscriptions_are_null(): void
    {
        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_ok' => Http::response([
                'id' => 'sub_ok',
                'status' => 'trialing',
                'livemode' => false,
                'metadata' => ['client_reference' => '01JREF', 'plan' => 'business'],
                'items' => ['data' => [['current_period_end' => 1900000000]]],
            ]),
            'api.stripe.com/v1/subscriptions/sub_gone' => Http::response(['error' => ['code' => 'resource_missing']], 404),
            'api.stripe.com/v1/subscriptions/sub_bad' => Http::response(['id' => 'sub_bad', 'status' => 'active', 'metadata' => []]),
            'api.stripe.com/v1/subscriptions/sub_down' => Http::response([], 500),
        ]);

        $state = $this->stripe()->retrieveSubscription('sub_ok');

        $this->assertNotNull($state);
        $this->assertSame(ProviderSubscriptionStatus::Active, $state->status);
        $this->assertSame('01JREF', $state->clientReference);
        $this->assertSame('business', $state->planSlug);
        $this->assertSame(1900000000, $state->currentPeriodEnd?->getTimestamp());
        $this->assertNull($this->stripe()->retrieveSubscription('sub_gone'));
        $this->assertNull($this->stripe()->retrieveSubscription('../customers'));

        foreach (['sub_bad', 'sub_down'] as $ref) {
            try {
                $this->stripe()->retrieveSubscription($ref);
                $this->fail($ref.' must raise ProviderRequestFailed.');
            } catch (ProviderRequestFailed) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_stripe_statuses_map_to_the_provider_statuses(): void
    {
        $map = ['active' => ProviderSubscriptionStatus::Active, 'past_due' => ProviderSubscriptionStatus::PastDue, 'unpaid' => ProviderSubscriptionStatus::PastDue, 'incomplete' => ProviderSubscriptionStatus::PastDue, 'canceled' => ProviderSubscriptionStatus::Canceled, 'incomplete_expired' => ProviderSubscriptionStatus::Canceled];

        $sequence = Http::sequence();

        foreach (array_keys($map) as $stripeStatus) {
            $sequence->push(['id' => 'sub_s', 'status' => $stripeStatus, 'current_period_end' => 1900000000, 'metadata' => ['client_reference' => 'r', 'plan' => 'start']]);
        }

        Http::fake(['api.stripe.com/*' => $sequence]);

        foreach ($map as $stripeStatus => $expected) {
            $this->assertSame($expected, $this->stripe()->retrieveSubscription('sub_s')?->status, $stripeStatus);
        }
    }

    public function test_a_stripe_checkout_end_to_end_activates_the_paid_subscription_through_the_webhook(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_e2e', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_e2e'])]);
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner);
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', ['plan' => 'start', 'cycle' => 'monthly', 'addons' => []])->assertRedirect();

        $session = CheckoutSession::withoutTenantScope()->sole();
        $this->assertSame('stripe', $session->provider);
        $this->assertSame('cs_test_e2e', $session->provider_session_ref);
        $this->assertFalse($session->livemode);

        Http::fake(['api.stripe.com/v1/subscriptions/sub_e2e' => Http::response([
            'id' => 'sub_e2e',
            'status' => 'active',
            'livemode' => false,
            'metadata' => ['client_reference' => $session->public_id, 'plan' => 'start'],
            'current_period_end' => CarbonImmutable::now()->addMonth()->getTimestamp(),
        ])]);

        $body = json_encode($this->stripeEvent('evt_e2e', 'checkout.session.completed', ['id' => 'cs_test_e2e', 'subscription' => 'sub_e2e']), JSON_THROW_ON_ERROR);

        $this->call('POST', '/billing/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $this->stripeHeaders($body)[StripePaymentProvider::SIGNATURE_HEADER], 'CONTENT_TYPE' => 'application/json'], $body)
            ->assertOk()
            ->assertExactJson(['received' => true]);

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(BillingMode::Paid, $subscription->billing_mode);
        $this->assertSame(CheckoutSession::COMPLETED, CheckoutSession::withoutTenantScope()->sole()->status);
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->sole()->status);
        $this->assertStringNotContainsString(self::KEY, (string) DB::table('billing_webhook_events')->value('payload'));
    }

    public function test_a_live_event_is_ignored_while_the_adapter_runs_in_test_mode(): void
    {
        $body = json_encode($this->stripeEvent('evt_live', 'invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1'], true), JSON_THROW_ON_ERROR);

        $this->call('POST', '/billing/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $this->stripeHeaders($body)[StripePaymentProvider::SIGNATURE_HEADER], 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();

        $this->assertSame(WebhookEvent::IGNORED, WebhookEvent::query()->sole()->status);
    }
}
