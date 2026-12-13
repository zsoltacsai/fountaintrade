<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Payments\CheckoutGate;
use FountainTrade\Billing\Payments\CheckoutNotAllowed;
use FountainTrade\Billing\Payments\CheckoutStarter;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class CheckoutTest extends TestCase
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
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $extra = []): array
    {
        return ['plan' => 'starter', 'cycle' => 'monthly', 'addons' => [], ...$extra];
    }

    private function checkoutSession(int $tenantId): CheckoutSession
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn (): CheckoutSession => CheckoutSession::query()->latest('id')->firstOrFail());
    }

    public function test_the_owner_starts_a_checkout_with_a_server_side_price_and_is_redirected_to_the_provider(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->post('/app/billing/checkout', $this->payload(['amount' => 1, 'amount_minor' => 1, 'currency' => 'EUR']))
            ->assertRedirect(route('billing.overview', ['checkout' => 'return']));

        $session = $this->checkoutSession($tenantId);
        $this->assertSame(CheckoutSession::PENDING, $session->status);
        $this->assertSame('starter', $session->plan_slug);
        $this->assertSame('HUF', $session->currency);
        $this->assertSame(5990, $session->amount_minor);
        $this->assertSame('fake', $session->provider);
        $this->assertFalse($session->livemode);
        $this->assertSame('cs_fake_000001', $session->provider_session_ref);

        $intent = $this->fake()->checkoutIntent('cs_fake_000001');
        $this->assertNotNull($intent);
        $this->assertSame($session->public_id, $intent->clientReference);
        $this->assertSame(5990, $intent->amountMinor);
        $this->assertSame('HUF', $intent->currency);
        $this->assertSame('billing:checkout:'.$session->public_id, $intent->operationKey);

        $audit = DB::table('core_audit_logs')->where('action', 'billing.checkout.started')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('"amount_minor":5990', (string) $audit->context);
        $this->assertStringNotContainsString('@', (string) $audit->context);
        $this->assertSame(0, DB::table('billing_subscriptions')->count());
    }

    public function test_addons_cannot_be_bought_online_and_no_session_or_provider_call_is_made(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->from('/app/billing/plans')
            ->post('/app/billing/checkout', $this->payload(['addons' => ['marketplace']]))
            ->assertSessionHasErrors(['checkout' => __('billing::checkout.errors.addons_unavailable')]);

        $this->assertSame(0, DB::table('billing_checkout_sessions')->count());
        $this->assertNull($this->fake()->checkoutIntent('cs_fake_000001'));
    }

    public function test_a_confirmed_payment_for_the_session_creates_the_paid_subscription_and_completes_it(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload(['plan' => 'business']))->assertRedirect();

        $session = $this->checkoutSession($tenantId);
        $state = $this->fake()->completeCheckout((string) $session->provider_session_ref);

        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        $this->postWebhook($this->webhookEvent('evt_session', 'checkout_completed', $state->ref))->assertOk();

        $subscription = $this->subscriptionOf($tenantId);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(BillingMode::Paid, $subscription->billing_mode);
        $this->assertSame('business', $subscription->plan_slug);
        $this->assertSame(CheckoutSession::COMPLETED, $this->checkoutSession($tenantId)->status);
        $this->assertSame($tenantId, ProviderSubscription::withoutTenantScope()->sole()->tenant_id);
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('business', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });
    }

    public function test_the_return_page_grants_nothing_and_only_reports_the_processing_state(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertRedirect();

        $this->actingAs($owner)->get('/app/billing?checkout=return')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('billing/Overview')->where('checkout_return', true)->where('subscription', null));

        $this->assertSame(0, DB::table('billing_subscriptions')->count());
        $this->actingAs($owner)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page->where('checkout_return', false));
    }

    public function test_only_the_owner_can_start_a_checkout_and_the_flag_gates_the_route(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post('/app/billing/checkout', $this->payload())->assertForbidden();
        $this->actingAs($manager)->get('/app/billing/plans')->assertInertia(fn (Assert $page): Assert => $page->where('can_checkout', false));

        $this->disableFeature('billing.checkout');
        $this->actingAs($manager)->post('/app/billing/checkout', $this->payload())->assertNotFound();
        $this->assertSame(0, CheckoutSession::withoutTenantScope()->count());
    }

    public function test_the_owner_sees_the_checkout_as_available_only_while_the_gate_is_open(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->get('/app/billing/plans')->assertInertia(fn (Assert $page): Assert => $page->where('can_checkout', true));

        config(['billing.mode' => 'live']);
        $this->actingAs($owner)->get('/app/billing/plans')->assertInertia(fn (Assert $page): Assert => $page->where('can_checkout', false));
    }

    public function test_a_live_configuration_never_reaches_the_fake_provider(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        config(['billing.mode' => 'live']);

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertSessionHasErrors('checkout');

        $this->assertSame(0, CheckoutSession::withoutTenantScope()->count());
    }

    public function test_production_closes_the_checkout_while_only_the_fake_provider_exists(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->assertSame('provider_unavailable', $this->app->make(CheckoutGate::class)->reason());
        $this->assertNull($this->app->make(CheckoutGate::class)->provider());

        try {
            $this->app->make(CheckoutStarter::class)->start($tenantId, 1, 'starter', [], BillingCycle::Monthly, 'https://example.test/ok', 'https://example.test/cancel');
            $this->fail('The checkout must not start in production with the Fake provider.');
        } catch (CheckoutNotAllowed $exception) {
            $this->assertSame('provider_unavailable', $exception->reason);
        }

        $this->assertSame(0, CheckoutSession::withoutTenantScope()->count());
    }

    public function test_a_workspace_outside_the_paid_countries_cannot_start_a_checkout(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        DB::table('tenants')->where('id', $tenantId)->update(['country_code' => 'PL']);
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertSessionHasErrors('checkout');

        $this->assertSame(0, CheckoutSession::withoutTenantScope()->count());
    }

    public function test_a_workspace_with_a_paid_subscription_cannot_start_another_checkout(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid);
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload())->assertSessionHasErrors('checkout');

        $this->assertSame(0, CheckoutSession::withoutTenantScope()->count());
    }

    public function test_an_unpriced_plan_or_invalid_input_is_rejected(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload(['plan' => 'no-such-plan']))->assertSessionHasErrors('checkout');
        $this->actingAs($owner)->post('/app/billing/checkout', $this->payload(['cycle' => 'weekly']))->assertSessionHasErrors('cycle');

        $this->assertSame(0, CheckoutSession::withoutTenantScope()->count());
    }

    public function test_a_new_checkout_expires_the_older_pending_one_of_the_same_workspace_only(): void
    {
        [$tenantA, $ownerA] = $this->tenantWithMember(SystemRole::Owner, 'Store A');
        [$tenantB, $ownerB] = $this->tenantWithMember(SystemRole::Owner, 'Store B');

        $this->actAsTenant($tenantA);
        $this->actingAs($ownerA)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $firstA = $this->checkoutSession($tenantA);

        $this->actAsTenant($tenantB);
        $this->actingAs($ownerB)->post('/app/billing/checkout', $this->payload())->assertRedirect();

        $this->assertSame(CheckoutSession::PENDING, $firstA->fresh()->status);

        $this->actAsTenant($tenantA);
        $this->actingAs($ownerA)->post('/app/billing/checkout', $this->payload(['cycle' => 'yearly']))->assertRedirect();

        $this->assertSame(CheckoutSession::EXPIRED, $firstA->fresh()->status);
        $this->assertSame(59900, $this->checkoutSession($tenantA)->amount_minor);
    }

    public function test_a_new_checkout_expires_the_replaced_session_at_the_provider_and_survives_an_expiry_failure(): void
    {
        [$tenantA, $ownerA] = $this->tenantWithMember(SystemRole::Owner, 'Store A');
        [$tenantB, $ownerB] = $this->tenantWithMember(SystemRole::Owner, 'Store B');
        $this->actAsTenant($tenantB);
        $this->actingAs($ownerB)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $this->actAsTenant($tenantA);
        $this->actingAs($ownerA)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $first = (string) $this->checkoutSession($tenantA)->provider_session_ref;

        $this->assertSame([], $this->fake()->expiredCheckouts());

        $this->actingAs($ownerA)->post('/app/billing/checkout', $this->payload(['cycle' => 'yearly']))->assertRedirect();

        $this->assertSame([$first], $this->fake()->expiredCheckouts());

        $this->fake()->failChanges();
        $this->actingAs($ownerA)->post('/app/billing/checkout', $this->payload())->assertRedirect();
        $this->assertSame(CheckoutSession::PENDING, $this->checkoutSession($tenantA)->status);
    }

    public function test_a_tenant_only_sees_its_own_checkout_sessions(): void
    {
        [$tenantA, $ownerA] = $this->tenantWithMember(SystemRole::Owner, 'Store A');
        [$tenantB] = $this->tenantWithMember(SystemRole::Owner, 'Store B');
        $this->actAsTenant($tenantA);
        $this->actingAs($ownerA)->post('/app/billing/checkout', $this->payload())->assertRedirect();

        $this->app->make(ManagesTenantContext::class)->runAs($tenantB, function (): void {
            $this->assertSame(0, CheckoutSession::query()->count());
        });
        $this->assertSame(1, CheckoutSession::withoutTenantScope()->where('tenant_id', $tenantA)->count());
    }
}
