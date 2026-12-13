<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Console\CheckBillingConfiguration;
use FountainTrade\Billing\Console\RunPayments;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class SubscriptionLinkGuardTest extends TestCase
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
     * @return array{0: int, 1: Subscription, 2: ProviderSubscriptionState}
     */
    private function linkedTenant(SubscriptionStatus $status): array
    {
        $tenantId = $this->createTenant();
        $subscription = $this->createSubscription($tenantId, $status, BillingMode::Paid, 'starter');
        $state = $this->fake()->createSubscription($subscription->public_id, 'starter', CarbonImmutable::now()->addDays(20), false, 5990, 'HUF', 'monthly');
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => $state->ref,
            'livemode' => false,
            'provider_status' => 'active',
            'current_period_end' => CarbonImmutable::now()->addDays(20),
        ]));

        return [$tenantId, $subscription, $state];
    }

    private function linkedRef(int $tenantId): string
    {
        return (string) ProviderSubscription::withoutTenantScope()->where('tenant_id', $tenantId)->sole()->provider_subscription_ref;
    }

    public function test_a_second_provider_subscription_never_replaces_the_link_of_an_active_paid_tenant(): void
    {
        [$tenantId, $subscription, $first] = $this->linkedTenant(SubscriptionStatus::Active);
        $second = $this->fake()->createSubscription($subscription->public_id, 'starter', CarbonImmutable::now()->addDays(30), false, 5990, 'HUF', 'monthly');

        $this->postWebhook($this->webhookEvent('evt_duplicate', 'invoice_paid', $second->ref))->assertOk();

        $this->assertSame($first->ref, $this->linkedRef($tenantId));
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame([], $this->fake()->cancelNowCalls());
        $event = WebhookEvent::query()->where('provider_event_id', 'evt_duplicate')->sole();
        $this->assertSame(WebhookEvent::FAILED, $event->status);
        $this->assertSame('duplicate_subscription', $event->error_code);
        $audit = DB::table('core_audit_logs')->where('action', 'billing.payment.duplicate_subscription')->sole();
        $this->assertStringContainsString($second->ref, (string) $audit->context);
        $this->assertStringContainsString($first->ref, (string) $audit->context);
    }

    public function test_an_open_duplicate_is_visible_on_the_payments_page_in_the_log_and_in_the_commands_until_it_is_resolved(): void
    {
        [, $subscription] = $this->linkedTenant(SubscriptionStatus::Active);
        $second = $this->fake()->createSubscription($subscription->public_id, 'starter', CarbonImmutable::now()->addDays(30), false, 5990, 'HUF', 'monthly');
        $this->postWebhook($this->webhookEvent('evt_dup_alert', 'invoice_paid', $second->ref))->assertOk();
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->get('/admin/billing/payments')
            ->assertInertia(fn (Assert $page): Assert => $page->where('duplicate_subscriptions', 1));

        Artisan::call(RunPayments::NAME);
        $this->assertStringContainsString('Duplicate provider subscriptions waiting for a manual decision: 1', Artisan::output());
        Artisan::call(CheckBillingConfiguration::NAME);
        $this->assertStringContainsString('Duplicate provider subscriptions waiting for a manual decision: 1', Artisan::output());

        $this->fake()->setStatus($second->ref, ProviderSubscriptionStatus::Canceled);
        $eventId = WebhookEvent::query()->where('provider_event_id', 'evt_dup_alert')->value('id');
        $this->actingAs($admin)->post('/admin/billing/payments/events/'.$eventId.'/reprocess', ['reason' => 'Duplicate cancelled at the provider'])->assertRedirect();

        $this->actingAs($admin)->get('/admin/billing/payments')
            ->assertInertia(fn (Assert $page): Assert => $page->where('duplicate_subscriptions', 0));
    }

    public function test_a_new_subscription_replaces_a_lingering_link_of_a_canceled_tenant_after_stopping_the_old_one(): void
    {
        [$tenantId, $subscription, $old] = $this->linkedTenant(SubscriptionStatus::Canceled);
        $new = $this->fake()->createSubscription($subscription->public_id, 'starter', CarbonImmutable::now()->addDays(30), false, 5990, 'HUF', 'monthly');

        $this->postWebhook($this->webhookEvent('evt_resubscribe', 'invoice_paid', $new->ref))->assertOk();

        $this->assertSame([['ref' => $old->ref, 'key' => 'billing:cancel_now:'.$old->ref]], $this->fake()->cancelNowCalls());
        $this->assertSame(ProviderSubscriptionStatus::Canceled, $this->fake()->retrieveSubscription($old->ref)?->status);
        $this->assertSame($new->ref, $this->linkedRef($tenantId));
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::query()->where('provider_event_id', 'evt_resubscribe')->sole()->status);
    }

    public function test_the_old_subscription_that_cannot_be_stopped_keeps_the_link_and_the_event_retryable(): void
    {
        [$tenantId, $subscription, $old] = $this->linkedTenant(SubscriptionStatus::Canceled);
        $new = $this->fake()->createSubscription($subscription->public_id, 'starter', CarbonImmutable::now()->addDays(30), false, 5990, 'HUF', 'monthly');
        $this->fake()->failChanges();

        $this->postWebhook($this->webhookEvent('evt_resubscribe_fail', 'invoice_paid', $new->ref));

        $this->assertSame($old->ref, $this->linkedRef($tenantId));
        $this->assertSame(SubscriptionStatus::Canceled, $this->subscriptionOf($tenantId)->status);
        $this->assertNotSame(WebhookEvent::PROCESSED, WebhookEvent::query()->where('provider_event_id', 'evt_resubscribe_fail')->sole()->status);
    }
}
