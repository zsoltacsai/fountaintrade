<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Guarantee;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Guarantee\TenantPriceQuoter;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\PlatformSetting;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Models\PriceLock;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Referral;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Payments\ProviderMode;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Referrals\ReferralProgram;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PriceGuaranteeTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
        $this->seedPrices();
        $this->enableFeature('billing.price-guarantee');
    }

    private function locks(): PriceLockManager
    {
        return $this->app->make(PriceLockManager::class);
    }

    private function raisePricesToVersionTwo(): void
    {
        Price::query()->where('price_version', 1)->get()->each(static function (Price $price): void {
            $copy = $price->replicate();
            $copy->price_version = 2;
            $copy->amount_minor = $price->amount_minor * 2;
            $copy->save();
        });
        Price::query()->where('price_version', 1)->update(['status' => Price::STATUS_RETIRED]);
    }

    /**
     * @return array{0: int, 1: Subscription, 2: User}
     */
    private function paidTenant(string $name = 'Guarantee Store'): array
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, $name);
        $this->actAsTenant($tenantId);

        return [$tenantId, $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'starter'), $owner];
    }

    private function sessionFor(int $tenantId, int $userId, int $version): CheckoutSession
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn (): CheckoutSession => CheckoutSession::query()->create([
            'public_id' => strtolower((string) Str::ulid()),
            'plan_slug' => 'starter',
            'cycle' => 'monthly',
            'currency' => 'HUF',
            'addons' => [],
            'amount_minor' => 5990,
            'price_version' => $version,
            'status' => CheckoutSession::PENDING,
            'provider' => 'fake',
            'livemode' => true,
            'created_by' => $userId,
            'expires_at' => now()->addHour(),
        ]));
    }

    private function openWindow(bool $open = true): void
    {
        PlatformSetting::query()->updateOrCreate(
            ['key' => PriceLockManager::WINDOW_SETTING],
            ['value' => ($open ? CarbonImmutable::now()->addMonth() : CarbonImmutable::now()->subDay())->toIso8601String()],
        );
    }

    /**
     * @return array{0: int, 1: User, 2: ProviderSubscriptionState}
     */
    private function startLiveCheckout(string $name = 'First Payer', ?string $taxNumber = '22222222-2-42', int $paidMinor = 5990): array
    {
        config(['billing.mode' => 'live']);
        $this->fake()->useMode(ProviderMode::Live);
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, $name);
        $this->profile($tenantId, $taxNumber);
        $this->actAsTenant($tenantId);
        $this->createSubscription($tenantId, SubscriptionStatus::Trialing, BillingMode::Trial, 'business');
        $this->actingAs($owner)->post('/app/billing/checkout', ['plan' => 'starter', 'cycle' => 'monthly', 'addons' => []])->assertRedirect();
        $session = CheckoutSession::withoutTenantScope()->where('tenant_id', $tenantId)->latest('id')->firstOrFail();
        $state = $this->fake()->createSubscription($session->public_id, 'starter', CarbonImmutable::now()->addDays(20), true, $session->amount_minor, 'HUF', 'monthly');
        $this->fake()->addPaidInvoice($state->ref, 'in_'.$state->ref, $paidMinor, 'HUF', true, 'subscription_create', 0, $session->amount_minor);

        return [$tenantId, $owner, $state];
    }

    private function profile(int $tenantId, ?string $taxNumber): void
    {
        $this->createProfile($tenantId, $taxNumber, 'owner'.$tenantId.'@example.test');
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['company_type' => 'company', 'vat_status' => 'general']);
    }

    private function referredBy(int $refereeId): int
    {
        $this->enableFeature('billing.referrals');
        [$referrerId] = $this->tenantWithMember(SystemRole::Owner, 'Referrer Store');
        $this->createSubscription($referrerId, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $this->profile($referrerId, '11111111-2-42');
        $program = $this->app->make(ReferralProgram::class);
        $this->assertSame('attributed', $program->attribute($refereeId, (string) $program->linkFor($referrerId)?->code, null));

        return $referrerId;
    }

    private function confirm(ProviderSubscriptionState $state, string $id, string $type = 'checkout_completed'): void
    {
        $this->postWebhook($this->webhookEvent($id, $type, $state->ref, true))->assertOk();
    }

    private function monthlyStartTotal(int $tenantId): int
    {
        return $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'starter', [], 'HUF', BillingCycle::Monthly)->total->minorAmount();
    }

    public function test_a_lock_keeps_the_locked_version_while_the_active_version_changes(): void
    {
        [$tenantId] = $this->paidTenant();
        [$otherTenant] = $this->paidTenant('Other Store');
        $unlocked = $this->monthlyStartTotal($tenantId);
        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $this->assertSame($unlocked, $this->monthlyStartTotal($tenantId));
        $this->assertSame($unlocked * 2, $this->monthlyStartTotal($otherTenant));
        $quote = $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'starter', [], 'HUF', BillingCycle::Monthly);
        $this->assertSame(1, $quote->priceVersion);
    }

    public function test_the_plan_selector_quote_uses_the_locked_version_for_the_workspace(): void
    {
        [$lockedTenant, $owner] = $this->tenantWithMember(SystemRole::Owner, 'Locked Store');
        $this->actAsTenant($lockedTenant);
        $this->createSubscription($lockedTenant, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $this->locks()->grant($lockedTenant, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $this->actingAs($owner)
            ->postJson('/app/billing/quote', ['plan' => 'starter', 'cycle' => 'monthly'])
            ->assertOk()
            ->assertJsonPath('total.amount', 5990);

        [$otherTenant, $other] = $this->tenantWithMember(SystemRole::Owner, 'Open Store');
        $this->actAsTenant($otherTenant);

        $this->actingAs($other)
            ->postJson('/app/billing/quote', ['plan' => 'starter', 'cycle' => 'monthly'])
            ->assertOk()
            ->assertJsonPath('total.amount', 11980);
    }

    public function test_the_lock_does_not_apply_to_another_currency_or_with_the_flag_off(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $eur = $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'starter', [], 'EUR', BillingCycle::Monthly);
        $this->assertSame(2, $eur->priceVersion);

        $this->disableFeature('billing.price-guarantee');
        $this->assertNull($this->locks()->activeFor($tenantId));
        $this->assertSame(2, $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'starter', [], 'HUF', BillingCycle::Monthly)->priceVersion);
    }

    public function test_an_expired_or_released_lock_no_longer_applies(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->assertNotNull($this->locks()->activeFor($tenantId));

        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn (): int => PriceLock::query()->update(['locked_until' => now()->subDay()]));
        $this->assertNull($this->locks()->activeFor($tenantId));

        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Again');
        $this->assertNotNull($this->locks()->activeFor($tenantId));
        $this->assertTrue($this->locks()->release($tenantId, null, 'Ended'));
        $this->assertNull($this->locks()->activeFor($tenantId));
        $this->assertFalse($this->locks()->release($tenantId, null, 'Ended'));
        $this->assertSame(1, PriceLock::withoutTenantScope()->count());
    }

    public function test_a_lock_survives_a_short_cancellation_but_not_a_long_one(): void
    {
        [$tenantId, $subscription] = $this->paidTenant();
        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Test');

        $subscription->forceFill(['canceled_at' => now()->subDays(10)])->save();
        $this->assertNotNull($this->locks()->activeFor($tenantId));

        $subscription->forceFill(['canceled_at' => now()->subDays(31)])->save();
        $this->assertNull($this->locks()->activeFor($tenantId));
    }

    public function test_grant_and_release_are_audited_and_isolated_between_tenants(): void
    {
        [$tenantId] = $this->paidTenant();
        [$otherTenant] = $this->paidTenant('Other Store');

        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Goodwill');
        $this->locks()->release($tenantId, null, 'Ended');

        $this->assertNull($this->locks()->activeFor($otherTenant));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_lock.granted')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_lock.released')->count());
    }

    public function test_the_commands_grant_and_release_a_lock_and_reject_missing_input(): void
    {
        [$tenantId] = $this->paidTenant();

        $this->assertSame(2, Artisan::call('ft:billing:price-lock:grant', ['tenant' => $tenantId]));
        $this->assertSame(0, Artisan::call('ft:billing:price-lock:grant', ['tenant' => $tenantId, '--currency' => 'HUF', '--reason' => 'Goodwill', '--months' => 6]));
        $this->assertNotNull($this->locks()->activeFor($tenantId));
        $this->assertSame(2, Artisan::call('ft:billing:price-lock:release', ['tenant' => $tenantId]));
        $this->assertSame(0, Artisan::call('ft:billing:price-lock:release', ['tenant' => $tenantId, '--reason' => 'Ended']));
        $this->assertNull($this->locks()->activeFor($tenantId));
    }

    public function test_the_window_command_sets_the_end_to_the_pilot_start_plus_six_months(): void
    {
        $this->assertSame(2, Artisan::call('ft:billing:price-lock:window', ['pilot_start' => 'tomorrow']));
        $this->assertSame(2, Artisan::call('ft:billing:price-lock:window', ['pilot_start' => '2027-01-15', '--months' => 0]));
        $this->assertNull(PlatformSetting::query()->where('key', PriceLockManager::WINDOW_SETTING)->first());

        $this->assertSame(0, Artisan::call('ft:billing:price-lock:window', ['pilot_start' => '2027-01-15']));

        $until = CarbonImmutable::parse((string) PlatformSetting::query()->where('key', PriceLockManager::WINDOW_SETTING)->firstOrFail()->value);
        $this->assertSame('2027-07-15', $until->toDateString());
        $this->assertSame('23:59:59', $until->format('H:i:s'));
    }

    public function test_the_grant_command_binds_the_lock_to_the_given_plan(): void
    {
        [$tenantId] = $this->paidTenant();

        $this->assertSame(0, Artisan::call('ft:billing:price-lock:grant', ['tenant' => $tenantId, '--currency' => 'HUF', '--reason' => 'Test', '--plan' => 'starter']));

        $this->assertSame('starter', PriceLock::withoutTenantScope()->sole()->plan_slug);
    }

    public function test_no_early_customer_lock_is_granted_without_the_owner_window_setting(): void
    {
        [$tenantId, $subscription, $owner] = $this->paidTenant();
        $session = $this->sessionFor($tenantId, $owner->id, 1);

        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState($session->public_id)));
        $this->openWindow(false);
        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState($session->public_id)));
        $this->assertSame(0, PriceLock::withoutTenantScope()->count());
        $this->assertNull($this->locks()->activeFor($tenantId));
    }

    public function test_the_early_customer_lock_takes_the_paid_version_and_never_falls_back_to_the_active_one(): void
    {
        [$tenantId, $subscription, $owner] = $this->paidTenant();
        $this->openWindow();
        $session = $this->sessionFor($tenantId, $owner->id, 1);
        $this->raisePricesToVersionTwo();
        $log = Log::spy();

        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState('unknown-reference')));
        $log->shouldHaveReceived('warning')->with('billing.price_lock.version_unknown', ['tenant' => $tenantId])->once();
        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState($session->public_id, false)));

        $lock = $this->locks()->grantEarlyCustomer($subscription, $this->liveState($session->public_id));
        $this->assertInstanceOf(PriceLock::class, $lock);
        $this->assertSame([PriceLock::EARLY_CUSTOMER, 1, $tenantId], [$lock->source, $lock->price_version, $lock->tenant_id]);
        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState($session->public_id)));
        $this->assertSame(1, PriceLock::withoutTenantScope()->count());
    }

    public function test_the_first_live_payment_grants_the_paid_version_lock_and_qualifies_the_referral(): void
    {
        $this->openWindow();
        [$tenantId, , $state] = $this->startLiveCheckout();
        $this->referredBy($tenantId);
        $this->raisePricesToVersionTwo();

        $this->confirm($state, 'evt_first');

        $lock = PriceLock::withoutTenantScope()->sole();
        $this->assertSame([$tenantId, PriceLock::EARLY_CUSTOMER, 1, 'starter'], [$lock->tenant_id, $lock->source, $lock->price_version, $lock->plan_slug]);
        $this->assertSame(Referral::QUALIFIED, Referral::query()->sole()->status);
    }

    public function test_a_zero_amount_live_checkout_grants_no_lock_and_does_not_qualify_the_referral(): void
    {
        $this->openWindow();
        [$tenantId, , $state] = $this->startLiveCheckout('Free Start', '22222222-2-42', 0);
        $this->referredBy($tenantId);

        $this->confirm($state, 'evt_free');

        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenantId)->status);
        $this->assertSame(0, PriceLock::withoutTenantScope()->count());
        $this->assertSame(Referral::ATTRIBUTED, Referral::query()->sole()->status);
        $this->assertNull(Referral::query()->sole()->first_paid_at);
    }

    public function test_the_first_positive_live_payment_starts_the_referral_clock_at_its_paid_time(): void
    {
        [$tenantId, , $state] = $this->startLiveCheckout('Clock Start', null);
        $this->referredBy($tenantId);

        $this->confirm($state, 'evt_clock');

        $referral = Referral::query()->sole();
        $this->assertSame(Referral::REVIEW, $referral->status);
        $this->assertNotNull($referral->first_paid_at);
        $this->assertTrue($referral->first_paid_at->diffInSeconds(now()) < 5);
    }

    public function test_a_renewal_payment_never_grants_a_lock_even_when_the_window_opens_later(): void
    {
        [$tenantId, , $state] = $this->startLiveCheckout();
        $this->confirm($state, 'evt_first');
        $this->assertSame(0, PriceLock::withoutTenantScope()->count());

        $this->openWindow();
        $this->confirm($state, 'evt_renewal', 'invoice_paid');

        $this->assertSame(0, PriceLock::withoutTenantScope()->count());
        $this->assertNull($this->locks()->activeFor($tenantId));
    }

    public function test_no_lock_is_granted_after_the_window_closed_but_the_referral_still_qualifies(): void
    {
        $this->openWindow(false);
        [$tenantId, , $state] = $this->startLiveCheckout();
        $this->referredBy($tenantId);

        $this->confirm($state, 'evt_late');

        $this->assertSame(0, PriceLock::withoutTenantScope()->count());
        $this->assertSame(Referral::QUALIFIED, Referral::query()->sole()->status);
    }

    public function test_a_referral_in_review_is_only_requalified_by_the_command_not_by_a_later_payment(): void
    {
        [$tenantId, , $state] = $this->startLiveCheckout('Missing Tax', null);
        $this->referredBy($tenantId);

        $this->confirm($state, 'evt_first');
        $this->assertSame(Referral::REVIEW, Referral::query()->sole()->status);

        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['tax_number' => '22222222-2-42']);
        $this->confirm($state, 'evt_renewal', 'invoice_paid');
        $this->assertSame(Referral::REVIEW, Referral::query()->sole()->status);

        $this->assertSame(0, Artisan::call('ft:billing:referrals:review', ['--requalify' => true]));
        $this->assertSame(Referral::QUALIFIED, Referral::query()->sole()->status);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.referral.review')->count());
    }

    public function test_events_arriving_together_stay_quiet_and_the_referral_still_qualifies(): void
    {
        $this->openWindow();
        [$tenantId, , $state] = $this->startLiveCheckout();
        $this->referredBy($tenantId);
        $this->locks()->grant($tenantId, 'HUF', PriceLock::EARLY_CUSTOMER, null, null);
        $log = Log::spy();

        $this->confirm($state, 'evt_checkout');
        $this->confirm($state, 'evt_invoice', 'invoice_paid');

        $log->shouldNotHaveReceived('error');
        $this->assertSame(1, PriceLock::withoutTenantScope()->count());
        $this->assertSame(Referral::QUALIFIED, Referral::query()->sole()->status);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.referral.qualified')->count());
    }

    public function test_an_upgrade_to_another_plan_is_priced_from_the_current_list_not_the_lock(): void
    {
        $this->fake()->useMode(ProviderMode::Test);
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, 'Upgrade Store');
        $this->actAsTenant($tenantId);
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $state = $this->fake()->createSubscription($subscription->public_id, 'starter', CarbonImmutable::now()->addDays(20), false, 5990, 'HUF', 'monthly');
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => $state->ref,
            'livemode' => false,
            'provider_status' => 'active',
            'current_period_end' => CarbonImmutable::now()->addDays(20),
        ]));
        $versionOneTotal = $this->monthlyTotal($tenantId, 'business');
        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $this->actingAs($owner)->post('/app/billing/change', ['plan' => 'business', 'cycle' => 'monthly'])->assertRedirect(route('billing.overview'));

        $calls = $this->fake()->changeCalls();
        $this->assertCount(1, $calls);
        $this->assertSame($versionOneTotal * 2, $calls[0]->amountMinor);
    }

    public function test_the_lock_covers_only_the_paid_plan_price_and_never_the_addons_or_another_plan(): void
    {
        [$tenantId] = $this->paidTenant();
        $listStartWithAddon = $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'starter', ['extra-location'], 'HUF', BillingCycle::Monthly)->total->minorAmount();
        $listStart = $this->monthlyStartTotal($tenantId);
        $listAddon = $listStartWithAddon - $listStart;
        $listBusiness = $this->monthlyTotal($tenantId, 'business');
        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $quoter = $this->app->make(TenantPriceQuoter::class);
        $withAddon = $quoter->quote($tenantId, 'starter', ['extra-location'], 'HUF', BillingCycle::Monthly);

        $this->assertSame($listStart + $listAddon * 2, $withAddon->total->minorAmount());
        $this->assertSame($listStart, $withAddon->lines[0]->amount->minorAmount());
        $this->assertSame($listBusiness * 2, $this->monthlyTotal($tenantId, 'business'));
    }

    public function test_the_lock_is_tied_to_the_plan_it_was_granted_for_and_ends_with_a_plan_change(): void
    {
        [$tenantId, $subscription] = $this->paidTenant();
        $quoter = $this->app->make(TenantPriceQuoter::class);
        $listStart = $this->monthlyStartTotal($tenantId);
        $listYearly = $quoter->quote($tenantId, 'starter', [], 'HUF', BillingCycle::Yearly)->total->minorAmount();
        $this->locks()->grant($tenantId, 'HUF', PriceLock::EARLY_CUSTOMER, null, null, 12, null, 'starter');
        $this->raisePricesToVersionTwo();

        $this->assertSame($listStart, $this->monthlyStartTotal($tenantId));
        $this->assertSame($listYearly, $quoter->quote($tenantId, 'starter', [], 'HUF', BillingCycle::Yearly)->total->minorAmount());

        Subscription::withoutTenantScope()->whereKey($subscription->id)->update(['plan_slug' => 'business']);

        $this->assertSame($listStart * 2, $this->monthlyStartTotal($tenantId));
    }

    public function test_the_plan_cards_show_the_locked_prices_to_a_locked_workspace_only(): void
    {
        [$lockedTenant, $owner] = $this->tenantWithMember(SystemRole::Owner, 'Locked Store');
        $this->actAsTenant($lockedTenant);
        $this->createSubscription($lockedTenant, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $listPrice = $this->monthlyTotal($lockedTenant, 'starter');
        $this->locks()->grant($lockedTenant, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $this->actingAs($owner)->get('/app/billing/plans')->assertInertia(fn (Assert $page): Assert => $page
            ->where('plans', fn ($plans): bool => $this->startMonthly($plans) === $listPrice));

        [$otherTenant, $other] = $this->tenantWithMember(SystemRole::Owner, 'Open Store');
        $this->actAsTenant($otherTenant);

        $this->actingAs($other)->get('/app/billing/plans')->assertInertia(fn (Assert $page): Assert => $page
            ->where('plans', fn ($plans): bool => $this->startMonthly($plans) === $listPrice * 2));
    }

    private function monthlyTotal(int $tenantId, string $plan): int
    {
        return $this->app->make(TenantPriceQuoter::class)->quote($tenantId, $plan, [], 'HUF', BillingCycle::Monthly)->total->minorAmount();
    }

    private function startMonthly(mixed $plans): int
    {
        foreach ($plans as $plan) {
            if ($plan['slug'] === 'starter') {
                return (int) $plan['monthly']['amount'];
            }
        }

        return -1;
    }

    private function liveState(string $clientReference, bool $livemode = true): ProviderSubscriptionState
    {
        return $this->fake()->createSubscription($clientReference, 'starter', CarbonImmutable::now()->addDays(20), $livemode, 5990, 'HUF', 'monthly');
    }
}
