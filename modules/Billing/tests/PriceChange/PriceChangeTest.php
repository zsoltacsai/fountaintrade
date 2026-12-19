<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\PriceChange;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Models\PriceChangeNotice;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Notifications\BillingNotice;
use FountainTrade\Billing\Payments\ProviderRequestFailed;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\PriceChange\InvalidPriceChange;
use FountainTrade\Billing\PriceChange\PriceChangeApplier;
use FountainTrade\Billing\PriceChange\PriceChangeClaim;
use FountainTrade\Billing\PriceChange\PriceChangeNotifier;
use FountainTrade\Billing\PriceChange\PriceChangeScheduler;
use FountainTrade\Billing\Subscriptions\SubscriptionChanges;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PriceChangeTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->enableCheckout();
        $this->seedPrices();
        $this->enableFeature('billing.price-change');
    }

    private function scheduler(): PriceChangeScheduler
    {
        return $this->app->make(PriceChangeScheduler::class);
    }

    private function applier(): PriceChangeApplier
    {
        return $this->app->make(PriceChangeApplier::class);
    }

    /**
     * @param  list<string>  $addons
     */
    private function priceOf(string $plan, array $addons = []): int
    {
        return $this->app->make(PublicPriceCatalog::class)->quote($plan, $addons, 'HUF', BillingCycle::Monthly)->total->minorAmount();
    }

    private function raisePricesToVersionTwo(int $factor = 2): void
    {
        Price::query()->where('price_version', 1)->get()->each(static function (Price $price) use ($factor): void {
            $copy = $price->replicate();
            $copy->price_version = 2;
            $copy->amount_minor = $price->amount_minor * $factor;
            $copy->save();
        });
        Price::query()->where('price_version', 1)->update(['status' => Price::STATUS_RETIRED]);
    }

    /**
     * @param  list<string>  $addons
     * @return array{0: int, 1: User, 2: ProviderSubscriptionState}
     */
    private function paidTenant(string $name = 'Price Store', string $plan = 'starter', array $addons = [], ?CarbonImmutable $periodEnd = null): array
    {
        [$tenantId, $owner] = $this->tenantWithMember(name: $name);
        $this->actAsTenant($tenantId);
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, $plan);
        Subscription::withoutTenantScope()->whereKey($subscription->id)->update(['addons' => $addons === [] ? null : json_encode($addons)]);
        $periodEnd ??= CarbonImmutable::now()->addDays(20);
        $state = $this->fake()->createSubscription($subscription->public_id, $plan, $periodEnd, false, $this->priceOf($plan, $addons), 'HUF', 'monthly', $addons);
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => $state->ref,
            'livemode' => false,
            'provider_status' => 'active',
            'current_period_end' => $periodEnd,
        ]));

        return [$tenantId, $owner, $state];
    }

    private function noticeOf(int $tenantId): ?PriceChangeNotice
    {
        return PriceChangeNotice::withoutTenantScope()->where('tenant_id', $tenantId)->first();
    }

    private function makeDue(?PriceChangeNotice $notice): void
    {
        $this->assertNotNull($notice);
        DB::table('billing_price_change_notices')->where('id', $notice->id)->update(['effective_at' => now()->addHours(6)]);
    }

    public function test_an_increase_is_scheduled_for_the_first_cycle_at_least_thirty_days_ahead_and_the_owner_is_notified(): void
    {
        [$tenantId, $owner, $state] = $this->paidTenant();
        $this->raisePricesToVersionTwo();

        $result = $this->scheduler()->schedule(2, 'Annual price review', null, false);

        $this->assertSame(['scheduled' => 1, 'skipped' => []], $result);
        $notice = $this->noticeOf($tenantId);
        $this->assertNotNull($notice);
        $this->assertSame(PriceChangeNotice::NOTIFIED, $notice->status);
        $this->assertSame(5990, $notice->old_amount_minor);
        $this->assertSame(11980, $notice->new_amount_minor);
        $this->assertSame('starter', $notice->plan_slug);
        $this->assertSame('monthly', $notice->cycle);
        $this->assertNotNull($notice->notified_at);
        $this->assertTrue($notice->effective_at->greaterThanOrEqualTo(now()->addDays(30)->subMinute()));
        $this->assertSame($state->currentPeriodEnd?->addMonthNoOverflow()->getTimestamp(), $notice->effective_at->getTimestamp());

        Notification::assertSentTo($owner, BillingNotice::class, static fn (BillingNotice $sent, array $channels): bool => $sent->toArray($owner)['kind'] === 'price_change'
            && in_array('mail', $channels, true)
            && in_array('database', $channels, true));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_change.scheduled')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_change.notified')->where('tenant_id', $tenantId)->count());
    }

    public function test_running_the_schedule_twice_creates_one_notice_and_one_message(): void
    {
        [$tenantId, $owner] = $this->paidTenant();
        $this->raisePricesToVersionTwo();

        $this->scheduler()->schedule(2, 'Annual price review', null, false);
        $second = $this->scheduler()->schedule(2, 'Annual price review', null, false);

        $this->assertSame(['scheduled' => 0, 'skipped' => ['already_scheduled' => 1]], $second);
        $this->assertSame(1, PriceChangeNotice::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        Notification::assertSentToTimes($owner, BillingNotice::class, 1);
    }

    public function test_the_schedule_needs_the_flag_and_the_active_version(): void
    {
        $this->paidTenant();
        $this->raisePricesToVersionTwo();

        try {
            $this->scheduler()->schedule(1, 'x', null, false);
            $this->fail('A retired version must be refused.');
        } catch (InvalidPriceChange $exception) {
            $this->assertSame(InvalidPriceChange::NOT_ACTIVE, $exception->reason);
        }

        $this->disableFeature('billing.price-change');

        try {
            $this->scheduler()->schedule(2, 'x', null, false);
            $this->fail('A disabled flag must be refused.');
        } catch (InvalidPriceChange $exception) {
            $this->assertSame(InvalidPriceChange::DISABLED, $exception->reason);
        }

        $this->assertSame(0, PriceChangeNotice::withoutTenantScope()->count());
        Notification::assertNothingSent();
    }

    public function test_a_dry_run_counts_without_writing_or_sending(): void
    {
        $this->paidTenant();
        $this->raisePricesToVersionTwo();

        $result = $this->scheduler()->schedule(2, 'x', null, true);

        $this->assertSame(1, $result['scheduled']);
        $this->assertSame(0, PriceChangeNotice::withoutTenantScope()->count());
        Notification::assertNothingSent();
    }

    public function test_unchanged_or_lower_prices_and_unsuitable_subscriptions_get_no_notice(): void
    {
        [$locked] = $this->paidTenant('Locked Store');
        $this->enableFeature('billing.price-guarantee');
        $this->app->make(PriceLockManager::class)->grant($locked, 'HUF', 'admin', null, 'early customer', 12, 1, 'starter');
        [, , $cancelingState] = $this->paidTenant('Canceling Store');
        $this->fake()->setCancelFlag($cancelingState->ref, true);
        [$unlinked] = $this->paidTenant('Unlinked Store');
        ProviderSubscription::withoutTenantScope()->where('tenant_id', $unlinked)->delete();
        [$trialTenant] = $this->tenantWithMember(name: 'Trial Store');
        $this->actAsTenant($trialTenant);
        $this->createSubscription($trialTenant, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');
        $this->raisePricesToVersionTwo();

        $result = $this->scheduler()->schedule(2, 'x', null, false);

        $this->assertSame(0, $result['scheduled']);
        $this->assertSame(['cancellation_pending' => 1, 'price_locked' => 1, 'provider_unlinked' => 1], $result['skipped']);
        $this->assertSame(0, PriceChangeNotice::withoutTenantScope()->count());
        Notification::assertNothingSent();
    }

    public function test_a_price_that_does_not_go_up_gets_no_notice(): void
    {
        $this->paidTenant();
        $this->raisePricesToVersionTwo(1);

        $result = $this->scheduler()->schedule(2, 'x', null, false);

        $this->assertSame(['scheduled' => 0, 'skipped' => ['not_increase' => 1]], $result);
    }

    public function test_the_new_price_includes_the_held_addons(): void
    {
        $addon = $this->app->make(PublicPriceCatalog::class)->addons('HUF', 'business')[0]->slug;
        [$tenantId] = $this->paidTenant('Addon Store', 'business', [$addon]);
        $before = $this->priceOf('business', [$addon]);
        $this->raisePricesToVersionTwo();

        $this->scheduler()->schedule(2, 'x', null, false);

        $notice = $this->noticeOf($tenantId);
        $this->assertNotNull($notice);
        $this->assertSame($before, $notice->old_amount_minor);
        $this->assertSame($before * 2, $notice->new_amount_minor);
        $this->assertSame([$addon], $notice->addons);
    }

    public function test_the_subscription_is_repriced_without_proration_only_when_the_cycle_turns_and_only_once(): void
    {
        [$tenantId, , $state] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $notice = $this->noticeOf($tenantId);
        $this->assertNotNull($notice);

        $early = $this->applier()->run();

        $this->assertSame(0, $early['applied']);
        $this->assertSame([], $this->fake()->changeCalls());

        $this->makeDue($notice);
        $due = $this->applier()->run();
        $again = $this->applier()->run();

        $this->assertSame(1, $due['applied']);
        $this->assertSame(0, $again['applied']);
        $this->assertCount(1, $this->fake()->changeCalls());
        $call = $this->fake()->changeCalls()[0];
        $this->assertFalse($call->prorate);
        $this->assertSame(11980, $call->amountMinor);
        $this->assertSame('starter', $call->planSlug);
        $this->assertSame('billing:price-change:'.$notice->id, $call->operationKey);
        $this->assertSame(11980, $this->fake()->retrieveSubscription($state->ref)?->amountMinor);
        $fresh = $this->noticeOf($tenantId);
        $this->assertSame(PriceChangeNotice::APPLIED, $fresh?->status);
        $this->assertNotNull($fresh->applied_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_change.applied')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_claimed_notice_is_handled_once_even_when_a_second_run_holds_a_stale_copy(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $stale = $this->noticeOf($tenantId);
        $this->assertNotNull($stale);
        $this->makeDue($stale);

        $lock = Cache::lock('billing:price-change:'.$stale->id, 60);
        $this->assertTrue($lock->get());
        $busy = $this->applier()->run();
        $this->assertSame(0, $busy['applied']);
        $this->assertSame([], $this->fake()->changeAttemptKeys());
        $lock->release();

        $this->assertSame(1, $this->applier()->run()['applied']);

        $calls = 0;
        $result = $this->app->make(PriceChangeClaim::class)->run($stale, PriceChangeNotice::NOTIFIED, static function () use (&$calls): string {
            $calls++;

            return 'ran';
        });

        $this->assertNull($result);
        $this->assertSame(0, $calls);
        $this->assertCount(1, $this->fake()->changeAttemptKeys());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_change.applied')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_stale_pending_copy_does_not_notify_twice(): void
    {
        [$tenantId, $owner] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $stale = $this->noticeOf($tenantId);
        $this->assertNotNull($stale);
        $stale->status = PriceChangeNotice::PENDING;

        $this->app->make(PriceChangeNotifier::class)->notify($stale);

        Notification::assertSentToTimes($owner, BillingNotice::class, 1);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_change.notified')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_cancellation_before_the_effective_date_stops_the_repricing(): void
    {
        [$tenantId, $owner] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $this->app->make(SubscriptionChanges::class)->scheduleCancel($tenantId, $owner->id);
        $this->makeDue($this->noticeOf($tenantId));

        $result = $this->applier()->run();

        $this->assertSame(1, $result['skipped']);
        $this->assertSame([], $this->fake()->changeCalls());
        $this->assertSame('cancellation_pending', $this->noticeOf($tenantId)?->skip_reason);
    }

    public function test_a_price_lock_granted_after_the_notice_stops_the_repricing(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $this->enableFeature('billing.price-guarantee');
        $this->app->make(PriceLockManager::class)->grant($tenantId, 'HUF', 'admin', null, 'goodwill', 6, 1, 'starter');
        $this->makeDue($this->noticeOf($tenantId));

        $this->applier()->run();

        $this->assertSame([], $this->fake()->changeCalls());
        $this->assertSame('price_locked', $this->noticeOf($tenantId)?->skip_reason);
    }

    public function test_a_plan_change_after_the_notice_makes_the_notice_obsolete(): void
    {
        [$tenantId, , $state] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $this->fake()->setPlan($state->ref, 'business');
        Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->update(['plan_slug' => 'business']);
        $this->makeDue($this->noticeOf($tenantId));

        $this->applier()->run();

        $this->assertSame([], $this->fake()->changeCalls());
        $this->assertSame('subscription_changed', $this->noticeOf($tenantId)?->skip_reason);
    }

    public function test_an_overdue_subscription_is_retried_later_and_a_provider_failure_ends_after_five_attempts(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $this->makeDue($this->noticeOf($tenantId));

        Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->update(['status' => SubscriptionStatus::PastDue->value]);
        $this->assertSame(1, $this->applier()->run()['deferred']);
        $this->assertSame(PriceChangeNotice::NOTIFIED, $this->noticeOf($tenantId)?->status);
        $this->assertSame([], $this->fake()->changeAttemptKeys());

        Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->update(['status' => SubscriptionStatus::Active->value]);
        $this->fake()->failChanges(true, new ProviderRequestFailed('provider_down'));

        for ($attempt = 1; $attempt < PriceChangeApplier::MAX_ATTEMPTS; $attempt++) {
            $this->assertSame(1, $this->applier()->run()['deferred']);
        }

        $this->assertSame(1, $this->applier()->run()['failed']);
        $notice = $this->noticeOf($tenantId);
        $this->assertSame(PriceChangeNotice::FAILED, $notice?->status);
        $this->assertSame(PriceChangeApplier::MAX_ATTEMPTS, $notice->attempts);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_change.failed')->count());

        $this->fake()->failChanges(false);
        $this->assertSame(0, $this->applier()->run()['applied']);
    }

    public function test_the_applier_does_nothing_while_the_flag_is_off(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $this->makeDue($this->noticeOf($tenantId));
        $this->disableFeature('billing.price-change');

        $result = $this->applier()->run();

        $this->assertSame(['notified' => 0, 'applied' => 0, 'skipped' => 0, 'deferred' => 0, 'failed' => 0], $result);
        $this->assertSame([], $this->fake()->changeCalls());
    }

    public function test_the_notice_is_shown_only_to_its_own_workspace(): void
    {
        [$tenantA, $ownerA] = $this->paidTenant('Store A');
        [$tenantB, $ownerB] = $this->paidTenant('Store B');
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        PriceChangeNotice::withoutTenantScope()->where('tenant_id', $tenantB)->update(['new_amount_minor' => 99999]);

        $digits = static fn (string $amount): string => (string) preg_replace('/\D/', '', $amount);
        $this->actingAs($ownerA)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page
            ->where('price_change.new', fn (string $new): bool => $digits($new) === '11980'));
        $this->actingAs($ownerB)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page
            ->where('price_change.new', fn (string $new): bool => $digits($new) === '99999'));
        $this->assertSame(1, PriceChangeNotice::withoutTenantScope()->where('tenant_id', $tenantA)->count());
    }

    public function test_the_overview_hides_the_notice_while_the_flag_is_off(): void
    {
        [, $owner] = $this->paidTenant();
        $this->raisePricesToVersionTwo();
        $this->scheduler()->schedule(2, 'x', null, false);
        $this->disableFeature('billing.price-change');

        $this->actingAs($owner)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page->where('price_change', null));
    }

    public function test_the_commands_schedule_and_run_the_price_change(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->raisePricesToVersionTwo();

        $this->assertSame(2, Artisan::call('ft:billing:price-change:schedule', ['version' => '2']));
        $this->assertSame(0, Artisan::call('ft:billing:price-change:schedule', ['version' => '2', '--reason' => 'Annual review', '--dry-run' => true]));
        $this->assertSame(0, PriceChangeNotice::withoutTenantScope()->count());
        $this->assertSame(0, Artisan::call('ft:billing:price-change:schedule', ['version' => '2', '--reason' => 'Annual review']));
        $this->assertSame(1, PriceChangeNotice::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->makeDue($this->noticeOf($tenantId));
        $this->assertSame(0, Artisan::call('ft:billing:price-change:run'));
        $this->assertSame(PriceChangeNotice::APPLIED, $this->noticeOf($tenantId)?->status);
    }
}
