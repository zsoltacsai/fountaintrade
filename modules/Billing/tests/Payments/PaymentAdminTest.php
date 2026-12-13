<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Console\RunPayments;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\ProviderReconciler;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PaymentAdminTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
        $this->admin = $this->platformAdmin();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        yield 'index' => ['get', '/admin/billing/payments'];
        yield 'reprocess' => ['post', '/admin/billing/payments/events/1/reprocess'];
    }

    #[DataProvider('routes')]
    public function test_members_and_guests_are_rejected(string $method, string $path): void
    {
        [, $member] = $this->tenantWithMember(SystemRole::Owner);

        $this->{$method.'Json'}($path)->assertUnauthorized();
        $this->actingAs($member)->{$method.'Json'}($path)->assertForbidden();
    }

    #[DataProvider('routes')]
    public function test_an_administrator_without_two_factor_is_sent_to_the_security_page(string $method, string $path): void
    {
        config(['platform.admins' => ['plain-admin@example.com']]);
        $admin = User::factory()->create(['email' => 'plain-admin@example.com', 'email_verified_at' => now()]);

        $this->actingAs($admin)->{$method}($path)->assertRedirect(route('security.edit'));
    }

    #[DataProvider('routes')]
    public function test_the_routes_are_404_while_the_checkout_flag_is_off(string $method, string $path): void
    {
        $this->disableFeature('billing.checkout');

        $this->actingAs($this->admin)->{$method}($path)->assertNotFound();
    }

    public function test_the_page_shows_the_provider_state_the_counts_and_the_log_without_secrets_or_payloads(): void
    {
        $this->postWebhook($this->webhookEvent('evt_a', 'customer.unknown', null))->assertOk();
        WebhookEvent::query()->create([
            'provider' => 'fake',
            'provider_event_id' => 'evt_failed',
            'event_type' => 'checkout_completed',
            'status' => WebhookEvent::FAILED,
            'error_code' => 'subscription_not_found',
            'payload' => '{"secret":"hidden"}',
            'received_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/billing/payments')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/billing/Payments')
                ->where('provider.name', 'fake')
                ->where('provider.mode', 'test')
                ->where('provider.secret_configured', true)
                ->where('checkout_enabled', true)
                ->where('counts.failed', 1)
                ->where('counts.ignored', 1)
                ->has('events.data', 2)
                ->has('drift', 0));

        $this->assertStringNotContainsString(self::SECRET, (string) $response->getContent());
        $this->assertStringNotContainsString('hidden', (string) $response->getContent());

        $this->actingAs($this->admin)->get('/admin/billing/payments?status=failed')
            ->assertInertia(fn (Assert $page): Assert => $page->has('events.data', 1)->where('events.data.0.error_code', 'subscription_not_found'));
    }

    public function test_a_failed_event_can_be_reprocessed_with_a_reason_and_it_is_audited(): void
    {
        $tenantId = $this->createTenant();
        $state = $this->fake()->createSubscription('01lateclientreference', 'starter');

        $this->postWebhook($this->webhookEvent('evt_late', 'checkout_completed', $state->ref))->assertOk();
        $event = WebhookEvent::query()->firstOrFail();
        $this->assertSame(WebhookEvent::FAILED, $event->status);

        $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business')
            ->forceFill(['public_id' => '01lateclientreference'])->saveQuietly();

        $this->actingAs($this->admin)->post('/admin/billing/payments/events/'.$event->id.'/reprocess', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(WebhookEvent::FAILED, $event->fresh()->status);

        $this->actingAs($this->admin)
            ->post('/admin/billing/payments/events/'.$event->id.'/reprocess', ['reason' => 'Subscription row now exists'])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-webhook-reprocessed');

        $this->assertSame(WebhookEvent::PROCESSED, $event->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);

        $audit = DB::table('core_audit_logs')->where('action', 'billing.webhook.reprocessed')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('Subscription row now exists', (string) $audit->context);
    }

    public function test_a_processed_event_cannot_be_reprocessed(): void
    {
        $this->postWebhook($this->webhookEvent('evt_done', 'customer.unknown', null))->assertOk();
        $event = WebhookEvent::query()->firstOrFail();

        $this->actingAs($this->admin)
            ->post('/admin/billing/payments/events/'.$event->id.'/reprocess', ['reason' => 'Try again'])
            ->assertSessionHas('status', 'billing-webhook-not-reprocessable');

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'billing.webhook.reprocessed')->count());
    }

    public function test_the_reconciler_flags_differences_without_fixing_them(): void
    {
        $tenantId = $this->createTenant();
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');
        $state = $this->fake()->createSubscription($subscription->public_id, 'starter');
        $this->postWebhook($this->webhookEvent('evt_ok', 'checkout_completed', $state->ref))->assertOk();
        $reconciler = $this->app->make(ProviderReconciler::class);

        $this->assertSame(['checked' => 1, 'drifted' => 0], $reconciler->reconcile(CarbonImmutable::now()));

        $this->fake()->setStatus($state->ref, ProviderSubscriptionStatus::Canceled);
        $this->assertSame(['checked' => 1, 'drifted' => 1], $reconciler->reconcile(CarbonImmutable::now()));
        $this->assertSame('provider_canceled_local_active', ProviderSubscription::withoutTenantScope()->firstOrFail()->drift);
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);

        $this->fake()->forget($state->ref);
        $reconciler->reconcile(CarbonImmutable::now());
        $this->assertSame('provider_subscription_missing', ProviderSubscription::withoutTenantScope()->firstOrFail()->drift);

        $this->actingAs($this->admin)->get('/admin/billing/payments')
            ->assertInertia(fn (Assert $page): Assert => $page->has('drift', 1)->where('drift.0.drift', 'provider_subscription_missing'));
    }

    public function test_old_webhook_payloads_are_dropped_but_the_metadata_stays(): void
    {
        $this->postWebhook($this->webhookEvent('evt_old', 'customer.unknown', null))->assertOk();
        $this->postWebhook($this->webhookEvent('evt_new', 'customer.unknown', null))->assertOk();
        WebhookEvent::query()->where('provider_event_id', 'evt_old')->update(['received_at' => now()->subDays(31)]);

        $this->assertSame(1, $this->app->make(ProviderReconciler::class)->prunePayloads(CarbonImmutable::now()));

        $old = WebhookEvent::query()->where('provider_event_id', 'evt_old')->firstOrFail();
        $this->assertNull($old->payload);
        $this->assertSame('unknown', $old->event_type);
        $this->assertNotNull(WebhookEvent::query()->where('provider_event_id', 'evt_new')->firstOrFail()->payload);
    }

    public function test_the_scheduled_command_runs_and_reports(): void
    {
        $this->assertSame(0, Artisan::call(RunPayments::NAME));
        $this->assertStringContainsString('Subscriptions checked: 0', Artisan::output());
    }
}
