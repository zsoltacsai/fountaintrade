<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Console\CheckBillingConfiguration;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\ProviderSubscription;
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
use FountainTrade\Billing\Payments\SubscriptionChangeIntent;
use FountainTrade\Billing\Payments\WebhookSignature;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StripePaymentProviderTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    private const string KEY = 'sk_test_dummykey0123456789';

    /**
     * @var array<string, mixed>
     */
    private array $subscriptionBody = [];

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
            'billing.stripe.product_id' => 'prod_test123',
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

    private function intent(string $currency = 'HUF', int $amount = 5990, BillingCycle $cycle = BillingCycle::Monthly): CheckoutIntent
    {
        return new CheckoutIntent('01JREF', 'starter', [], $cycle, $currency, $amount, 'https://app.test/ok', 'https://app.test/cancel', 'billing:checkout:01JREF');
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
                && $request->hasHeader('Stripe-Version', '2025-09-30.clover')
                && $data['mode'] === 'subscription'
                && $data['client_reference_id'] === '01JREF'
                && $data['line_items'][0]['price_data']['unit_amount'] === 599000
                && $data['line_items'][0]['price_data']['currency'] === 'huf'
                && $data['line_items'][0]['price_data']['recurring']['interval'] === 'month'
                && $data['subscription_data']['metadata']['client_reference'] === '01JREF'
                && $data['subscription_data']['metadata']['plan'] === 'starter'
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

    public function test_the_pinned_api_version_is_sent_when_none_is_configured(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_3', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_3'])]);

        $this->stripe()->createCheckout($this->intent('HUF', 5990, BillingCycle::Monthly));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Stripe-Version', '2025-09-30.clover'));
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

        Http::assertSentCount(2);

        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_x', 'url' => 'http://insecure.test/pay'])]);

        $this->expectException(ProviderRequestFailed::class);
        $this->stripe()->createCheckout($this->intent());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool, 2: string|null}>
     */
    public static function gateScenarios(): array
    {
        return [
            'test mode with a test key' => [[], false, null],
            'live mode with a test key' => [['billing.mode' => 'live'], false, 'mode_mismatch'],
            'test mode with a live key' => [['billing.stripe.secret_key' => 'sk_live_dummykey0123456789'], false, 'mode_mismatch'],
            'live mode with a live key' => [['billing.mode' => 'live', 'billing.stripe.secret_key' => 'sk_live_dummykey0123456789'], false, null],
            'a publishable key' => [['billing.stripe.secret_key' => 'pk_test_not_a_secret_key'], false, 'credentials_mismatch'],
            'no key' => [['billing.stripe.secret_key' => null], false, 'credentials_mismatch'],
            'no webhook secret' => [['billing.webhook_secrets' => []], false, 'credentials_mismatch'],
            'test mode in production' => [[], true, 'production_test_mode'],
            'live mode in production' => [['billing.mode' => 'live', 'billing.stripe.secret_key' => 'sk_live_dummykey0123456789'], true, null],
        ];
    }

    public function test_a_rate_limited_response_is_not_retried_and_reports_the_stripe_code(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['code' => 'rate_limit', 'message' => 'Too many requests']], 429)]);

        try {
            $this->stripe()->createCheckout($this->intent());
            $this->fail('A 429 must raise ProviderRequestFailed.');
        } catch (ProviderRequestFailed $exception) {
            $this->assertSame('rate_limit', $exception->reason);
            $this->assertSame(429, $exception->status);
        }

        Http::assertSentCount(1);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    #[DataProvider('gateScenarios')]
    public function test_the_gate_requires_a_key_matching_the_configured_mode_and_a_webhook_secret(array $config, bool $production, ?string $expected): void
    {
        config($config);

        if ($production) {
            $this->app->detectEnvironment(static fn (): string => 'production');
        }

        $this->assertSame($expected, $this->gateReason());
    }

    public function test_the_adapter_mode_follows_the_key_prefix(): void
    {
        $this->assertSame(ProviderMode::Test, $this->stripe()->mode());

        config(['billing.stripe.secret_key' => 'rk_live_dummykey0123456789']);
        $this->assertSame(ProviderMode::Live, $this->stripe()->mode());
    }

    public function test_the_configuration_check_fails_for_a_closed_real_provider_and_passes_otherwise(): void
    {
        $codes = [Artisan::call(CheckBillingConfiguration::NAME)];

        $this->app->detectEnvironment(static fn (): string => 'production');
        $codes[] = Artisan::call(CheckBillingConfiguration::NAME);
        $closedOutput = Artisan::output();

        config(['billing.mode' => 'live', 'billing.stripe.secret_key' => 'sk_live_dummykey0123456789']);
        $codes[] = Artisan::call(CheckBillingConfiguration::NAME);

        config(['billing.payment_provider' => 'fake', 'billing.mode' => 'test']);
        $codes[] = Artisan::call(CheckBillingConfiguration::NAME);

        $this->assertSame([0, 1, 0, 0], $codes);
        $this->assertStringContainsString('production_test_mode', $closedOutput);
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
        $map = ['active' => ProviderSubscriptionStatus::Active, 'past_due' => ProviderSubscriptionStatus::PastDue, 'unpaid' => ProviderSubscriptionStatus::PastDue, 'incomplete' => ProviderSubscriptionStatus::PastDue, 'canceled' => ProviderSubscriptionStatus::Canceled, 'incomplete_expired' => ProviderSubscriptionStatus::Canceled, 'paused' => ProviderSubscriptionStatus::Paused];

        $sequence = Http::sequence();

        foreach (array_keys($map) as $stripeStatus) {
            $sequence->push(['id' => 'sub_s', 'status' => $stripeStatus, 'current_period_end' => 1900000000, 'metadata' => ['client_reference' => 'r', 'plan' => 'starter']]);
        }

        Http::fake(['api.stripe.com/*' => $sequence]);

        foreach ($map as $stripeStatus => $expected) {
            $this->assertSame($expected, $this->stripe()->retrieveSubscription('sub_s')?->status, $stripeStatus);
        }
    }

    /**
     * @return array{0: int, 1: CheckoutSession}
     */
    private function startedStripeCheckout(): array
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_e2e', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_e2e'])]);
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner);
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', ['plan' => 'starter', 'cycle' => 'monthly', 'addons' => []])->assertRedirect();

        return [$tenantId, CheckoutSession::withoutTenantScope()->sole()];
    }

    private function confirmStripeSubscription(CheckoutSession $session, string $plan = 'starter', ?int $unitAmount = 599000, string $currency = 'huf'): void
    {
        $body = [
            'id' => 'sub_e2e',
            'status' => 'active',
            'livemode' => false,
            'metadata' => ['client_reference' => $session->public_id, 'plan' => $plan],
            'items' => ['data' => [['quantity' => 1, 'current_period_end' => CarbonImmutable::now()->addMonth()->getTimestamp(), 'price' => array_filter(['unit_amount' => $unitAmount, 'currency' => $currency], static fn (mixed $value): bool => $value !== null)]]],
        ];
        $this->subscriptionBody = $body;
        Http::fake(['api.stripe.com/v1/subscriptions/sub_e2e' => fn () => Http::response($this->subscriptionBody)]);

        $payload = json_encode($this->stripeEvent('evt_e2e', 'checkout.session.completed', ['id' => 'cs_test_e2e', 'subscription' => 'sub_e2e']), JSON_THROW_ON_ERROR);

        $this->call('POST', '/billing/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $this->stripeHeaders($payload)[StripePaymentProvider::SIGNATURE_HEADER], 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertOk()
            ->assertExactJson(['received' => true]);
    }

    public function test_a_stripe_checkout_end_to_end_activates_the_paid_subscription_through_the_webhook(): void
    {
        [$tenantId, $session] = $this->startedStripeCheckout();

        $this->assertSame('stripe', $session->provider);
        $this->assertSame('cs_test_e2e', $session->provider_session_ref);
        $this->assertFalse($session->livemode);

        $this->confirmStripeSubscription($session);

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(BillingMode::Paid, $subscription->billing_mode);
        $this->assertSame(CheckoutSession::COMPLETED, CheckoutSession::withoutTenantScope()->sole()->status);
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->sole()->status);
        $this->assertStringNotContainsString(self::KEY, (string) DB::table('billing_webhook_events')->value('payload'));
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: string, 3: string}>
     */
    public static function mismatchingSubscriptions(): array
    {
        return [
            'a different amount' => ['starter', 100000, 'huf', 'amount_mismatch'],
            'a different currency' => ['starter', 599000, 'eur', 'amount_mismatch'],
            'a different plan' => ['business', 599000, 'huf', 'plan_mismatch'],
            'no price at all' => ['starter', null, 'huf', 'amount_mismatch'],
            'an amount not divisible by one hundred' => ['starter', 599050, 'huf', 'amount_mismatch'],
        ];
    }

    #[DataProvider('mismatchingSubscriptions')]
    public function test_a_payment_that_does_not_match_the_session_is_not_activated_and_is_flagged(string $plan, ?int $unitAmount, string $currency, string $code): void
    {
        [$tenantId, $session] = $this->startedStripeCheckout();

        $this->confirmStripeSubscription($session, $plan, $unitAmount, $currency);

        $event = WebhookEvent::query()->sole();
        $this->assertSame(WebhookEvent::FAILED, $event->status);
        $this->assertSame($code, $event->error_code);
        $this->assertSame(0, DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(CheckoutSession::PENDING, $session->fresh()->status);

        $audit = DB::table('core_audit_logs')->where('action', 'billing.payment.mismatch')->sole();
        $this->assertSame('billing_checkout', $audit->subject_type);
        $this->assertSame($session->public_id, $audit->subject_id);
        $this->assertStringContainsString('"expected_amount_minor":5990', (string) $audit->context);
        $this->assertStringNotContainsString(self::KEY, (string) $audit->context);
    }

    public function test_the_amount_and_currency_are_read_back_in_the_internal_unit(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'sub_p', 'status' => 'active', 'metadata' => ['client_reference' => 'r', 'plan' => 'starter'], 'items' => ['data' => [['quantity' => 1, 'price' => ['unit_amount' => 599000, 'currency' => 'huf']]]]])]);

        $state = $this->stripe()->retrieveSubscription('sub_p');

        $this->assertSame(5990, $state?->amountMinor);
        $this->assertSame('HUF', $state->currency);
        $this->assertSame(1990, ProviderMoney::fromStripe(1990, 'eur'));
        $this->assertNull(ProviderMoney::fromStripe(599050, 'huf'));
    }

    public function test_a_paused_stripe_subscription_changes_nothing_locally(): void
    {
        [$tenantId, $session] = $this->startedStripeCheckout();
        $this->confirmStripeSubscription($session);
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);

        $this->subscriptionBody = ['id' => 'sub_e2e', 'status' => 'paused', 'livemode' => false, 'metadata' => ['client_reference' => $session->public_id, 'plan' => 'starter']];
        $payload = json_encode($this->stripeEvent('evt_paused', 'customer.subscription.updated', ['id' => 'sub_e2e']), JSON_THROW_ON_ERROR);

        $this->call('POST', '/billing/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $this->stripeHeaders($payload)[StripePaymentProvider::SIGNATURE_HEADER], 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();

        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame('paused', ProviderSubscription::withoutTenantScope()->sole()->provider_status);
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->where('provider_event_id', 'evt_paused')->sole()->status);
    }

    public function test_a_live_event_is_ignored_while_the_adapter_runs_in_test_mode(): void
    {
        $body = json_encode($this->stripeEvent('evt_live', 'invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1'], true), JSON_THROW_ON_ERROR);

        $this->call('POST', '/billing/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $this->stripeHeaders($body)[StripePaymentProvider::SIGNATURE_HEADER], 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();

        $this->assertSame(WebhookEvent::IGNORED, WebhookEvent::query()->sole()->status);
    }

    public function test_the_cancel_flag_is_set_at_stripe_with_an_idempotency_key_and_a_bad_reference_never_reaches_the_api(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_c1' => Http::response(['id' => 'sub_c1'])]);

        $this->stripe()->setCancelAtPeriodEnd('sub_c1', true, 'billing:cancel:7');
        $this->stripe()->setCancelAtPeriodEnd('sub_c1', false, 'billing:cancel:8');

        $flags = [];
        $keys = [];
        Http::assertSent(function (Request $request) use (&$flags, &$keys): bool {
            $flags[] = $request->data()['cancel_at_period_end'] ?? null;
            $keys[] = $request->header('Idempotency-Key')[0] ?? null;

            return $request->method() === 'POST' && $request->hasHeader('Authorization', 'Bearer '.self::KEY);
        });
        $this->assertSame(['true', 'false'], $flags);
        $this->assertSame(['billing:cancel:7', 'billing:cancel:8'], $keys);

        try {
            $this->stripe()->setCancelAtPeriodEnd('../customers/cus_1', true, 'k');
            $this->fail('A malformed reference must be refused.');
        } catch (ProviderRequestFailed) {
            Http::assertSentCount(2);
        }
    }

    public function test_a_plan_change_reuses_the_subscription_item_and_prorates_with_the_server_side_price(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_p1' => Http::response(['id' => 'sub_p1', 'items' => ['data' => [['id' => 'si_77']]]])]);

        $this->stripe()->changeSubscription('sub_p1', new SubscriptionChangeIntent('business', BillingCycle::Yearly, 'HUF', 19900, 'billing:change:1:business:yearly:start'));

        $posted = [];
        Http::assertSent(function (Request $request) use (&$posted): bool {
            if ($request->method() === 'POST') {
                $posted[] = $request;
            }

            return true;
        });
        $this->assertCount(1, $posted);
        $data = $posted[0]->data();
        $this->assertSame('si_77', $data['items'][0]['id']);
        $this->assertSame(1990000, $data['items'][0]['price_data']['unit_amount']);
        $this->assertSame('huf', $data['items'][0]['price_data']['currency']);
        $this->assertSame('year', $data['items'][0]['price_data']['recurring']['interval']);
        $this->assertSame('always_invoice', $data['proration_behavior']);
        $this->assertSame('prod_test123', $data['items'][0]['price_data']['product']);
        $this->assertArrayNotHasKey('product_data', $data['items'][0]['price_data']);
        $this->assertSame('error_if_incomplete', $data['payment_behavior']);
        $this->assertSame('business', $data['metadata']['plan']);
        $this->assertTrue($posted[0]->hasHeader('Idempotency-Key', 'billing:change:1:business:yearly:start'));
    }

    public function test_a_repricing_without_proration_sends_no_invoice_and_no_payment_behavior(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_p2' => Http::response(['id' => 'sub_p2', 'items' => ['data' => [['id' => 'si_88']]]])]);

        $this->stripe()->changeSubscription('sub_p2', new SubscriptionChangeIntent('starter', BillingCycle::Monthly, 'HUF', 11980, 'billing:price-change:9', false));

        $posted = [];
        Http::assertSent(function (Request $request) use (&$posted): bool {
            if ($request->method() === 'POST') {
                $posted[] = $request;
            }

            return true;
        });
        $this->assertCount(1, $posted);
        $data = $posted[0]->data();
        $this->assertSame('none', $data['proration_behavior']);
        $this->assertArrayNotHasKey('payment_behavior', $data);
        $this->assertSame(1198000, $data['items'][0]['price_data']['unit_amount']);
        $this->assertTrue($posted[0]->hasHeader('Idempotency-Key', 'billing:price-change:9'));
    }

    public function test_a_plan_change_without_a_configured_product_is_refused_before_any_request(): void
    {
        Http::fake();
        config(['billing.stripe.product_id' => null]);

        try {
            $this->stripe()->changeSubscription('sub_p1', new SubscriptionChangeIntent('business', BillingCycle::Monthly, 'HUF', 7990, 'k'));
            $this->fail('A missing product must be refused.');
        } catch (ProviderRequestFailed $exception) {
            $this->assertSame('missing_product', $exception->reason);
        }

        Http::assertNothingSent();
    }

    public function test_a_replaced_checkout_session_is_expired_at_stripe_and_a_malformed_reference_is_refused(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_old/expire' => Http::response(['id' => 'cs_test_old', 'status' => 'expired'])]);

        $this->stripe()->expireCheckout('cs_test_old');

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.stripe.com/v1/checkout/sessions/cs_test_old/expire');

        $this->expectException(ProviderRequestFailed::class);
        $this->stripe()->expireCheckout('../customers/cus_1');
    }

    public function test_cancel_now_deletes_the_subscription_with_an_idempotency_key(): void
    {
        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_c1' => Http::sequence()
                ->push(['id' => 'sub_c1', 'status' => 'active'])
                ->push(['id' => 'sub_c1', 'status' => 'canceled']),
        ]);

        $this->stripe()->cancelNow('sub_c1', 'billing:cancel_now:sub_c1');

        $deleted = [];
        Http::assertSent(function (Request $request) use (&$deleted): bool {
            if ($request->method() === 'DELETE') {
                $deleted[] = $request;
            }

            return true;
        });
        $this->assertCount(1, $deleted);
        $this->assertSame('https://api.stripe.com/v1/subscriptions/sub_c1', $deleted[0]->url());
        $this->assertTrue($deleted[0]->hasHeader('Idempotency-Key', 'billing:cancel_now:sub_c1'));
    }

    public function test_a_delete_that_finds_the_subscription_gone_counts_as_success(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_race' => Http::sequence()
            ->push(['id' => 'sub_race', 'status' => 'active'])
            ->push(['error' => ['code' => 'resource_missing']], 404)]);

        $this->stripe()->cancelNow('sub_race', 'k');

        Http::assertSentCount(2);
    }

    public function test_a_retried_plan_change_whose_target_price_is_already_in_place_sends_no_update(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_done' => Http::response([
            'id' => 'sub_done',
            'metadata' => ['plan' => 'business'],
            'items' => ['data' => [['id' => 'si_1', 'quantity' => 1, 'price' => ['unit_amount' => 1990000, 'currency' => 'huf', 'recurring' => ['interval' => 'year']]]]],
        ])]);

        $this->stripe()->changeSubscription('sub_done', new SubscriptionChangeIntent('business', BillingCycle::Yearly, 'HUF', 19900, 'k'));

        Http::assertSentCount(1);
        Http::assertNotSent(static fn (Request $request): bool => $request->method() === 'POST');
    }

    public function test_cancel_now_sends_nothing_for_an_already_canceled_or_missing_subscription(): void
    {
        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_done' => Http::response(['id' => 'sub_done', 'status' => 'canceled']),
            'api.stripe.com/v1/subscriptions/sub_gone' => Http::response(['error' => ['code' => 'resource_missing']], 404),
        ]);

        $this->stripe()->cancelNow('sub_done', 'k1');
        $this->stripe()->cancelNow('sub_gone', 'k2');

        Http::assertSentCount(2);
        Http::assertNotSent(static fn (Request $request): bool => $request->method() === 'DELETE');
    }

    public function test_cancel_now_surfaces_provider_errors_and_malformed_references(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_err' => Http::response(['error' => ['code' => 'api_error']], 500)]);

        try {
            $this->stripe()->cancelNow('sub_err', 'k');
            $this->fail('A provider error must surface.');
        } catch (ProviderRequestFailed $exception) {
            $this->assertSame(500, $exception->status);
        }

        $this->expectException(ProviderRequestFailed::class);
        $this->stripe()->cancelNow('../customers/cus_1', 'k');
    }

    public function test_a_plan_change_without_a_subscription_item_or_after_a_declined_payment_fails_safely(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_none' => Http::response(['id' => 'sub_none', 'items' => ['data' => []]])]);
        $change = new SubscriptionChangeIntent('business', BillingCycle::Monthly, 'HUF', 7990, 'k');

        try {
            $this->stripe()->changeSubscription('sub_none', $change);
            $this->fail('A subscription without an item must raise.');
        } catch (ProviderRequestFailed) {
            Http::assertSentCount(1);
        }

        Http::fake(fn (Request $request) => $request->method() === 'GET'
            ? Http::response(['id' => 'sub_dec', 'items' => ['data' => [['id' => 'si_1']]]])
            : Http::response(['error' => ['code' => 'card_declined', 'message' => 'Your card was declined.']], 402));

        try {
            $this->stripe()->changeSubscription('sub_dec', $change);
            $this->fail('A declined payment must raise.');
        } catch (ProviderRequestFailed $exception) {
            $this->assertSame(402, $exception->status);
        }
    }

    public function test_the_portal_session_is_created_for_the_subscription_customer_and_only_https_urls_are_returned(): void
    {
        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_pt' => Http::response(['id' => 'sub_pt', 'customer' => 'cus_9']),
            'api.stripe.com/v1/billing_portal/sessions' => Http::sequence()
                ->push(['url' => 'https://billing.stripe.com/p/session/test_1'])
                ->push(['url' => 'http://insecure.test/p']),
        ]);

        $this->assertSame('https://billing.stripe.com/p/session/test_1', $this->stripe()->portalUrl('sub_pt', 'https://app.test/app/billing'));

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/v1/billing_portal/sessions')
            && $request->data() === ['customer' => 'cus_9', 'return_url' => 'https://app.test/app/billing']);

        $this->expectException(ProviderRequestFailed::class);
        $this->stripe()->portalUrl('sub_pt', 'https://app.test/app/billing');
    }

    public function test_paid_invoices_are_listed_for_the_subscription_and_converted_to_the_internal_unit(): void
    {
        Http::fake(['api.stripe.com/v1/invoices*' => Http::response(['data' => [
            [
                'id' => 'in_1',
                'currency' => 'huf',
                'total' => 599000,
                'total_taxes' => [['amount' => 0]],
                'livemode' => false,
                'billing_reason' => 'subscription_cycle',
                'status_transitions' => ['paid_at' => 1900000100],
                'lines' => ['data' => [['period' => ['start' => 1900000000, 'end' => 1902592000]]]],
            ],
            ['id' => 'in_2', 'currency' => 'eur', 'total' => 1990, 'tax' => 380, 'livemode' => true],
            ['id' => 'in_bad', 'currency' => 'huf', 'total' => 599050],
            ['currency' => 'eur', 'total' => 100],
        ]])]);

        $invoices = $this->stripe()->paidInvoices('sub_inv');

        $this->assertCount(2, $invoices);
        $this->assertSame(['in_1', 'HUF', 5990, 0, 'subscription_cycle', false], [$invoices[0]->ref, $invoices[0]->currency, $invoices[0]->grossMinor, $invoices[0]->taxMinor, $invoices[0]->reason, $invoices[0]->livemode]);
        $this->assertSame(1900000100, $invoices[0]->paidAt?->getTimestamp());
        $this->assertSame(1902592000, $invoices[0]->periodEnd?->getTimestamp());
        $this->assertSame(['in_2', 'EUR', 1990, 380, true], [$invoices[1]->ref, $invoices[1]->currency, $invoices[1]->grossMinor, $invoices[1]->taxMinor, $invoices[1]->livemode]);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), '/v1/invoices?')
            && str_contains($request->url(), 'subscription=sub_inv')
            && str_contains($request->url(), 'status=paid'));

        $this->expectException(ProviderRequestFailed::class);
        $this->stripe()->paidInvoices('../customers');
    }

    public function test_more_than_one_page_of_paid_invoices_is_read_with_the_cursor(): void
    {
        $first = array_map(static fn (int $n): array => ['id' => 'in_'.$n, 'currency' => 'huf', 'total' => 599000, 'livemode' => false], range(1, 100));
        Http::fake(['api.stripe.com/v1/invoices*' => Http::sequence()
            ->push(['data' => $first, 'has_more' => true])
            ->push(['data' => [['id' => 'in_101', 'currency' => 'huf', 'total' => 599000, 'livemode' => false]], 'has_more' => false]),
        ]);

        $invoices = $this->stripe()->paidInvoices('sub_page');

        $this->assertCount(101, $invoices);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'starting_after=in_100'));
    }

    public function test_a_list_that_never_ends_fails_instead_of_silently_truncating(): void
    {
        Http::fake(['api.stripe.com/v1/invoices*' => Http::response(['data' => [['id' => 'in_x', 'currency' => 'huf', 'total' => 599000]], 'has_more' => true])]);

        $this->expectException(ProviderRequestFailed::class);
        $this->stripe()->paidInvoices('sub_endless');
    }

    public function test_the_paid_amount_is_the_gross_and_the_total_is_kept_for_comparison(): void
    {
        Http::fake(['api.stripe.com/v1/invoices*' => Http::response(['data' => [
            ['id' => 'in_c', 'currency' => 'huf', 'total' => 599000, 'amount_paid' => 199000, 'livemode' => false],
        ]])]);

        $invoice = $this->stripe()->paidInvoices('sub_credit')[0];

        $this->assertSame([1990, 5990], [$invoice->grossMinor, $invoice->totalMinor]);
    }

    public function test_the_cancel_flag_cycle_and_customer_are_read_back_from_stripe(): void
    {
        Http::fake(['api.stripe.com/v1/subscriptions/sub_rb' => Http::response([
            'id' => 'sub_rb',
            'status' => 'active',
            'customer' => 'cus_5',
            'cancel_at_period_end' => true,
            'metadata' => ['client_reference' => 'r', 'plan' => 'starter'],
            'items' => ['data' => [['price' => ['unit_amount' => 599000, 'currency' => 'huf', 'recurring' => ['interval' => 'year']], 'current_period_end' => 1900000000]]],
        ])]);

        $state = $this->stripe()->retrieveSubscription('sub_rb');

        $this->assertNotNull($state);
        $this->assertTrue($state->cancelAtPeriodEnd);
        $this->assertSame('yearly', $state->cycle);
        $this->assertSame('cus_5', $state->customerRef);
    }
}
