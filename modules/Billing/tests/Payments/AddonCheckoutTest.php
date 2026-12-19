<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\CheckoutIntent;
use FountainTrade\Billing\Payments\StripePaymentProvider;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class AddonCheckoutTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
        $this->enableFeature('billing.addon-checkout');
        $this->seedPrices();
    }

    /**
     * @param  list<string>  $addons
     * @return array<string, mixed>
     */
    private function payload(string $plan, array $addons): array
    {
        return ['plan' => $plan, 'cycle' => 'monthly', 'addons' => $addons];
    }

    private function checkoutSession(int $tenantId): CheckoutSession
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn (): CheckoutSession => CheckoutSession::query()->latest('id')->firstOrFail());
    }

    /**
     * @param  list<string>  $addons
     */
    private function priceOf(string $plan, array $addons): int
    {
        return $this->app->make(PublicPriceCatalog::class)->quote($plan, $addons, 'HUF', BillingCycle::Monthly)->total->minorAmount();
    }

    /**
     * @return list<string>
     */
    private function tenantAddons(int $tenantId): array
    {
        $addons = $this->app->make(TenantDirectory::class)->find($tenantId)?->addons ?? [];
        sort($addons);

        return array_values($addons);
    }

    /**
     * @param  list<string>  $addons
     * @return array{0: int, 1: User, 2: CheckoutSession}
     */
    private function startedCheckout(string $plan, array $addons, string $name = 'Addon Store'): array
    {
        [$tenantId, $owner] = $this->tenantWithMember(name: $name);
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload($plan, $addons))->assertRedirect();

        return [$tenantId, $owner, $this->checkoutSession($tenantId)];
    }

    private function confirm(CheckoutSession $session, string $eventId = 'evt_addon'): void
    {
        $state = $this->fake()->completeCheckout((string) $session->provider_session_ref);
        $this->postWebhook($this->webhookEvent($eventId, 'checkout_completed', $state->ref))->assertOk();
    }

    public function test_a_checkout_with_addons_stores_the_server_side_total_and_sends_the_sorted_addons_to_the_provider(): void
    {
        [, , $session] = $this->startedCheckout('business', ['extra-user', 'ai-pack', 'extra-user']);

        $this->assertSame(['ai-pack', 'extra-user'], $session->addons);
        $this->assertSame($this->priceOf('business', ['ai-pack', 'extra-user']), $session->amount_minor);
        $this->assertGreaterThan($this->priceOf('business', []), $session->amount_minor);
        $this->assertSame(['ai-pack', 'extra-user'], $this->fake()->checkoutIntent('cs_fake_000001')?->addons);
        $this->assertSame($session->amount_minor, $this->fake()->checkoutIntent('cs_fake_000001')?->amountMinor);
    }

    public function test_the_client_amount_is_ignored_when_addons_are_bought(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', [...$this->payload('starter', ['extra-location']), 'amount_minor' => 1])->assertRedirect();

        $this->assertSame($this->priceOf('starter', ['extra-location']), $this->checkoutSession($tenantId)->amount_minor);
    }

    public function test_addons_stay_unavailable_while_the_addon_flag_is_off(): void
    {
        $this->disableFeature('billing.addon-checkout');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->from('/app/billing/plans')
            ->post('/app/billing/checkout', $this->payload('starter', ['extra-location']))
            ->assertSessionHasErrors(['checkout' => __('billing::checkout.errors.addons_unavailable')]);

        $this->assertSame(0, DB::table('billing_checkout_sessions')->count());
    }

    public function test_an_addon_the_plan_is_not_eligible_for_or_an_unknown_one_creates_no_session(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        foreach (['extra-user', 'no-such-addon'] as $slug) {
            $this->actingAs($owner)
                ->from('/app/billing/plans')
                ->post('/app/billing/checkout', $this->payload('starter', [$slug]))
                ->assertSessionHasErrors(['checkout' => __('billing::checkout.errors.price_unavailable')]);
        }

        $this->assertSame(0, DB::table('billing_checkout_sessions')->count());
        $this->assertNull($this->fake()->checkoutIntent('cs_fake_000001'));
    }

    public function test_the_confirmed_payment_activates_the_plan_with_the_addons_and_the_entitlements_follow(): void
    {
        [$tenantId, , $session] = $this->startedCheckout('starter', ['extra-location']);

        $this->confirm($session);

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(BillingMode::Paid, $subscription->billing_mode);
        $this->assertSame(['extra-location'], $subscription->addons);
        $this->assertSame(['extra-location'], $this->tenantAddons($tenantId));
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->sole()->status);
    }

    public function test_a_checkout_without_addons_leaves_the_subscription_addon_free(): void
    {
        [$tenantId, , $session] = $this->startedCheckout('starter', []);

        $this->confirm($session);

        $this->assertNull($this->subscriptionOf($tenantId)->addons);
        $this->assertSame([], $this->tenantAddons($tenantId));
    }

    public function test_a_provider_subscription_with_other_addons_than_the_session_is_not_activated(): void
    {
        [$tenantId, , $session] = $this->startedCheckout('starter', ['extra-location']);
        $state = $this->fake()->createSubscription($session->public_id, 'starter', null, false, $session->amount_minor, 'HUF', 'monthly', []);

        $this->postWebhook($this->webhookEvent('evt_wrong_addons', 'checkout_completed', $state->ref))->assertOk();

        $event = WebhookEvent::query()->sole();
        $this->assertSame(WebhookEvent::FAILED, $event->status);
        $this->assertSame('addons_mismatch', $event->error_code);
        $this->assertSame(0, DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(CheckoutSession::PENDING, $session->fresh()->status);
        $audit = DB::table('core_audit_logs')->where('action', 'billing.payment.mismatch')->sole();
        $this->assertStringContainsString('"expected_addons":"extra-location"', (string) $audit->context);
    }

    public function test_the_addons_of_one_workspace_never_reach_another(): void
    {
        [$otherTenant, $otherOwner] = $this->tenantWithMember(name: 'Other Store');
        $this->createSubscription($otherTenant, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        [$tenantId, , $session] = $this->startedCheckout('starter', ['extra-location'], 'Buyer Store');

        $this->confirm($session);

        $this->assertSame(['extra-location'], $this->tenantAddons($tenantId));
        $this->assertSame([], $this->tenantAddons($otherTenant));
        $this->assertNull($this->subscriptionOf($otherTenant)->addons);
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner)->get('/app/billing')->assertOk();
    }

    public function test_an_upgrade_keeps_charging_the_addons_the_workspace_holds(): void
    {
        [$tenantId, $owner, $session] = $this->startedCheckout('starter', ['extra-location']);
        $this->confirm($session);

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])->assertRedirect(route('billing.overview'));

        $calls = $this->fake()->changeCalls();
        $this->assertCount(1, $calls);
        $this->assertSame($this->priceOf('business', ['extra-location']), $calls[0]->amountMinor);
        $this->assertGreaterThan($this->priceOf('business', []), $calls[0]->amountMinor);
        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame('business', $subscription->plan_slug);
        $this->assertSame(['extra-location'], $subscription->addons);
        $this->assertSame(['extra-location'], $this->tenantAddons($tenantId));
    }

    public function test_a_comped_grant_drops_the_paid_addons(): void
    {
        [$tenantId, , $session] = $this->startedCheckout('starter', ['extra-location']);
        $this->confirm($session);

        $this->administration()->grantComped($tenantId, 'friend', null, User::factory()->create()->id, 'Friend takeover');

        $this->assertNull($this->subscriptionOf($tenantId)->addons);
        $this->assertSame([], $this->tenantAddons($tenantId));
    }

    public function test_the_plan_selector_offers_only_the_eligible_addons_and_only_behind_the_flag(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->get('/app/billing/plans')->assertInertia(fn (Assert $page): Assert => $page
            ->has('addons')
            ->where('addons.0.slug', fn (string $slug): bool => $slug !== '')
            ->has('addons.0.eligible_plans'));

        $this->disableFeature('billing.addon-checkout');
        $this->actingAs($owner)->get('/app/billing/plans')->assertInertia(fn (Assert $page): Assert => $page->missing('addons'));
    }

    public function test_the_stripe_checkout_carries_the_addons_in_the_subscription_metadata_and_the_one_total(): void
    {
        config(['billing.payment_provider' => 'stripe', 'billing.mode' => 'test', 'billing.stripe.secret_key' => 'sk_test_dummykey0123456789']);
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_addons', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_addons'])]);

        $this->app->make(StripePaymentProvider::class)->createCheckout(new CheckoutIntent('01JREF', 'business', ['ai-pack', 'extra-user'], BillingCycle::Monthly, 'HUF', 20470, 'https://app.test/ok', 'https://app.test/cancel', 'billing:checkout:01JREF'));
        $this->app->make(StripePaymentProvider::class)->createCheckout(new CheckoutIntent('01JREG', 'starter', [], BillingCycle::Monthly, 'HUF', 5990, 'https://app.test/ok', 'https://app.test/cancel', 'billing:checkout:01JREG'));

        Http::assertSent(fn (Request $request): bool => ($request->data()['client_reference_id'] ?? null) === '01JREF'
            && count($request->data()['line_items']) === 1
            && $request->data()['line_items'][0]['price_data']['unit_amount'] === 2047000
            && $request->data()['line_items'][0]['price_data']['product_data']['name'] === 'Vendolum business + ai-pack, extra-user'
            && $request->data()['subscription_data']['metadata']['addons'] === 'ai-pack,extra-user'
            && $request->data()['subscription_data']['metadata']['plan'] === 'business');
        Http::assertSent(fn (Request $request): bool => ($request->data()['client_reference_id'] ?? null) === '01JREG'
            && ! array_key_exists('addons', $request->data()['subscription_data']['metadata'])
            && $request->data()['line_items'][0]['price_data']['product_data']['name'] === 'Vendolum starter');
    }

    public function test_the_stripe_subscription_addons_are_read_back_sorted_and_junk_is_dropped(): void
    {
        config(['billing.payment_provider' => 'stripe', 'billing.mode' => 'test', 'billing.stripe.secret_key' => 'sk_test_dummykey0123456789']);
        Http::fake(['api.stripe.com/v1/subscriptions/sub_addons' => Http::response([
            'id' => 'sub_addons',
            'status' => 'active',
            'livemode' => false,
            'metadata' => ['client_reference' => '01JREF', 'plan' => 'business', 'addons' => 'extra-user,ai-pack,Bad Slug,extra-user'],
            'items' => ['data' => [['current_period_end' => 1900000000, 'price' => ['unit_amount' => 2047000, 'currency' => 'huf', 'recurring' => ['interval' => 'month']]]]],
        ])]);

        $state = $this->app->make(StripePaymentProvider::class)->retrieveSubscription('sub_addons');

        $this->assertNotNull($state);
        $this->assertSame(['ai-pack', 'extra-user'], $state->addons);
        $this->assertSame(20470, $state->amountMinor);
        $this->assertSame(CarbonImmutable::createFromTimestamp(1900000000)->getTimestamp(), $state->currentPeriodEnd?->getTimestamp());
    }
}
