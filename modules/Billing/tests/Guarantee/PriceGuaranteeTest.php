<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Guarantee;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Guarantee\TenantPriceQuoter;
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
     * @return array{0: int, 1: Subscription}
     */
    private function paidTenant(string $name = 'Guarantee Store'): array
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Owner, $name);
        $this->actAsTenant($tenantId);

        return [$tenantId, $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'start')];
    }

    private function monthlyStartTotal(int $tenantId): int
    {
        return $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'start', [], 'HUF', BillingCycle::Monthly)->total->minorAmount();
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
        $quote = $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'start', [], 'HUF', BillingCycle::Monthly);
        $this->assertSame(1, $quote->priceVersion);
    }

    public function test_the_plan_selector_quote_uses_the_locked_version_for_the_workspace(): void
    {
        [$lockedTenant, $owner] = $this->tenantWithMember(SystemRole::Owner, 'Locked Store');
        $this->actAsTenant($lockedTenant);
        $this->createSubscription($lockedTenant, SubscriptionStatus::Active, BillingMode::Paid, 'start');
        $this->locks()->grant($lockedTenant, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $this->actingAs($owner)
            ->postJson('/app/billing/quote', ['plan' => 'start', 'cycle' => 'monthly'])
            ->assertOk()
            ->assertJsonPath('total.amount', 3990);

        [$otherTenant, $other] = $this->tenantWithMember(SystemRole::Owner, 'Open Store');
        $this->actAsTenant($otherTenant);

        $this->actingAs($other)
            ->postJson('/app/billing/quote', ['plan' => 'start', 'cycle' => 'monthly'])
            ->assertOk()
            ->assertJsonPath('total.amount', 7980);
    }

    public function test_the_lock_does_not_apply_to_another_currency_or_with_the_flag_off(): void
    {
        [$tenantId] = $this->paidTenant();
        $this->locks()->grant($tenantId, 'HUF', PriceLock::ADMIN, null, 'Test');
        $this->raisePricesToVersionTwo();

        $eur = $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'start', [], 'EUR', BillingCycle::Monthly);
        $this->assertSame(2, $eur->priceVersion);

        $this->disableFeature('billing.price-guarantee');
        $this->assertNull($this->locks()->activeFor($tenantId));
        $this->assertSame(2, $this->app->make(TenantPriceQuoter::class)->quote($tenantId, 'start', [], 'HUF', BillingCycle::Monthly)->priceVersion);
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

    public function test_no_early_customer_lock_is_granted_without_the_owner_window_setting(): void
    {
        [$tenantId, $subscription] = $this->paidTenant();

        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState('HUF')));
        $this->assertSame(0, PriceLock::withoutTenantScope()->count());

        PlatformSetting::query()->create(['key' => PriceLockManager::WINDOW_SETTING, 'value' => CarbonImmutable::now()->subDay()->toIso8601String()]);
        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState('HUF')));
        $this->assertSame(0, PriceLock::withoutTenantScope()->count());
        $this->assertNull($this->locks()->activeFor($tenantId));
    }

    public function test_an_early_customer_lock_is_granted_once_for_a_live_payment_inside_the_window(): void
    {
        [$tenantId, $subscription] = $this->paidTenant();
        PlatformSetting::query()->create(['key' => PriceLockManager::WINDOW_SETTING, 'value' => CarbonImmutable::now()->addMonth()->toIso8601String()]);

        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState('HUF', false)));

        $lock = $this->locks()->grantEarlyCustomer($subscription, $this->liveState('HUF'));
        $this->assertInstanceOf(PriceLock::class, $lock);
        $this->assertSame(PriceLock::EARLY_CUSTOMER, $lock->source);
        $this->assertSame($tenantId, $lock->tenant_id);
        $this->assertNull($this->locks()->grantEarlyCustomer($subscription, $this->liveState('HUF')));
        $this->assertSame(1, PriceLock::withoutTenantScope()->count());
    }

    public function test_a_live_invoice_webhook_grants_the_early_customer_lock_and_qualifies_the_referral(): void
    {
        $this->fake()->useMode(ProviderMode::Live);
        PlatformSetting::query()->create(['key' => PriceLockManager::WINDOW_SETTING, 'value' => CarbonImmutable::now()->addMonth()->toIso8601String()]);
        $this->enableFeature('billing.referrals');
        [$referrerId] = $this->tenantWithMember(SystemRole::Owner, 'Referrer Store');
        [$tenantId, $subscription] = $this->paidTenant();
        foreach ([[$referrerId, '11111111-2-42'], [$tenantId, '22222222-2-42']] as [$profileTenant, $taxNumber]) {
            $this->createProfile($profileTenant, $taxNumber, 'owner'.$profileTenant.'@example.test');
            DB::table('core_tenant_profiles')->where('tenant_id', $profileTenant)->update(['company_type' => 'company', 'vat_status' => 'general']);
        }
        Referral::query()->create(['link_id' => $this->app->make(ReferralProgram::class)->linkFor($referrerId)->id, 'referrer_tenant_id' => $referrerId, 'referee_tenant_id' => $tenantId, 'status' => Referral::ATTRIBUTED]);
        $state = $this->fake()->createSubscription($subscription->public_id, 'start', CarbonImmutable::now()->addDays(20), true, 3990, 'HUF', 'monthly');
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => $state->ref,
            'livemode' => true,
            'provider_status' => 'active',
            'current_period_end' => CarbonImmutable::now()->addDays(20),
        ]));
        $this->fake()->addPaidInvoice($state->ref, 'in_guarantee', 3990, 'HUF', true);

        $this->postWebhook($this->webhookEvent('evt_guarantee', 'invoice_paid', $state->ref, true))->assertOk();

        $lock = PriceLock::withoutTenantScope()->sole();
        $this->assertSame($tenantId, $lock->tenant_id);
        $this->assertSame(PriceLock::EARLY_CUSTOMER, $lock->source);
        $this->assertSame(Referral::QUALIFIED, Referral::query()->sole()->status);
    }

    private function liveState(string $currency, bool $livemode = true): ProviderSubscriptionState
    {
        return $this->fake()->createSubscription('ref-'.bin2hex(random_bytes(3)), 'start', CarbonImmutable::now()->addDays(20), $livemode, 3990, $currency, 'monthly');
    }
}
