<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Coupons;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\CouponRedemption;
use FountainTrade\Billing\Contracts\CouponRejected;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Coupons\CouponIssuer;
use FountainTrade\Billing\Coupons\FriendRegistrationSwitch;
use FountainTrade\Billing\Models\Coupon;
use FountainTrade\Billing\Models\CouponCode as CouponCodeModel;
use FountainTrade\Billing\Models\CouponRedemption as CouponRedemptionModel;
use FountainTrade\Billing\Models\SubscriptionEvent;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CouponRedemptionTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCoupons();
    }

    private function redeemer(): CouponRedemption
    {
        return $this->app->make(CouponRedemption::class);
    }

    public function test_a_valid_code_starts_a_comped_subscription_and_is_used_up(): void
    {
        $tenantId = $this->createTenant();
        [, $user] = $this->tenantWithMember();
        $code = $this->issueCode('friend', 6);

        $data = $this->redeemer()->redeem($tenantId, strtolower($code), $user->id);

        $this->assertSame(SubscriptionStatus::Active, $data->status);
        $this->assertSame(BillingMode::Comped, $data->billingMode);
        $this->assertSame('friend', $data->planSlug);
        $this->assertEqualsWithDelta(CarbonImmutable::now()->addMonths(6)->timestamp, $data->compedUntil?->timestamp, 5);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('friend', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });

        $stored = CouponCodeModel::query()->sole();
        $this->assertNotNull($stored->redeemed_at);
        $this->assertSame(1, CouponRedemptionModel::withoutTenantScope()->where('tenant_id', $tenantId)->count());

        $event = SubscriptionEvent::withoutTenantScope()->where('tenant_id', $tenantId)->sole();
        $this->assertSame('coupon:'.$stored->coupon_id, $event->source);

        $audit = DB::table('core_audit_logs')->where('action', 'billing.coupon.redeemed')->sole();
        $this->assertSame($tenantId, (int) $audit->tenant_id);
        $this->assertSame($user->id, (int) $audit->actor_id);
        $this->assertStringNotContainsString(str_replace('-', '', $code), (string) $audit->context);
    }

    public function test_a_code_is_stored_only_as_a_hash(): void
    {
        $code = $this->issueCode();
        $stored = CouponCodeModel::query()->sole();

        $this->assertSame(hash('sha256', str_replace('-', '', $code)), $stored->code_hash);
        $this->assertSame(substr(str_replace('-', '', $code), -4), $stored->code_hint);
        $this->assertStringNotContainsString(str_replace('-', '', $code), json_encode($stored->getAttributes(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function failures(): iterable
    {
        yield 'unknown' => ['unknown'];
        yield 'malformed' => ['malformed'];
        yield 'used' => ['used'];
        yield 'revoked' => ['revoked'];
        yield 'deactivated coupon' => ['inactive'];
        yield 'expired' => ['expired'];
        yield 'other country' => ['country'];
        yield 'switch off' => ['switch_off'];
    }

    #[DataProvider('failures')]
    public function test_every_failure_looks_the_same_and_changes_nothing(string $case): void
    {
        $tenantId = $this->createTenant();
        [, $user] = $this->tenantWithMember();
        $code = match ($case) {
            'unknown' => 'AAAA-BBBB-CCCC-DDDD',
            'malformed' => 'not a code',
            'expired' => $this->issueCode('friend', null, CarbonImmutable::now()->addSecond()),
            'country' => $this->issueCode('friend', null, null, ['DE']),
            default => $this->issueCode(),
        };

        match ($case) {
            'used' => CouponCodeModel::query()->update(['redeemed_at' => now()]),
            'revoked' => CouponCodeModel::query()->update(['revoked_at' => now()]),
            'inactive' => Coupon::query()->update(['is_active' => false]),
            'expired' => Coupon::query()->update(['expires_at' => now()->subDay()]),
            'switch_off' => $this->app->make(FriendRegistrationSwitch::class)->set(false, 1, 'Off'),
            default => null,
        };

        try {
            $this->redeemer()->redeem($tenantId, $code, $user->id);
            $this->fail('The code must be rejected.');
        } catch (CouponRejected $exception) {
            $this->assertSame('The code cannot be redeemed.', $exception->getMessage());
        }

        $this->assertFalse($this->redeemer()->check($tenantId, $code));
        $this->assertSame(0, DB::table('billing_subscriptions')->count());
        $this->assertSame(0, DB::table('billing_coupon_redemptions')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.coupon.redemption_rejected')->count());
    }

    public function test_a_code_cannot_be_redeemed_twice_and_a_tenant_takes_one_per_coupon(): void
    {
        $first = $this->createTenant('First');
        $second = $this->createTenant('Second');
        $issued = $this->app->make(CouponIssuer::class)->issue('Batch', 'friend', null, null, null, null, 2, 1, 'Test');
        [$one, $two] = $issued['codes'];

        $this->redeemer()->redeem($first, $one, 1);

        $this->assertFalse($this->redeemer()->check($second, $one));
        $this->assertFalse($this->redeemer()->check($first, $two));
        $this->assertTrue($this->redeemer()->check($second, $two));
    }

    public function test_two_codes_of_one_coupon_cannot_both_be_redeemed_by_the_same_tenant(): void
    {
        $tenantId = $this->createTenant();
        $issued = $this->app->make(CouponIssuer::class)->issue('Batch', 'friend', null, null, null, null, 2, 1, 'Test');
        [$one, $two] = $issued['codes'];

        $this->redeemer()->redeem($tenantId, $one, 1);

        try {
            $this->redeemer()->redeem($tenantId, $two, 1);
            $this->fail('The second code must be rejected.');
        } catch (CouponRejected $exception) {
            $this->assertSame('The code cannot be redeemed.', $exception->getMessage());
        }

        $this->assertSame(1, CouponRedemptionModel::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, CouponCodeModel::query()->whereNull('redeemed_at')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.coupon.redemption_rejected')->count());
    }

    public function test_a_failed_grant_gives_the_code_back(): void
    {
        $tenantId = $this->createTenant();
        $code = $this->issueCode();
        Coupon::query()->update(['plan_grant_slug' => 'no-such-plan']);

        try {
            $this->redeemer()->redeem($tenantId, $code, 1);
            $this->fail('The grant must fail.');
        } catch (CouponRejected) {
            $this->addToAssertionCount(1);
        }

        $this->assertNull(CouponCodeModel::query()->sole()->redeemed_at);
        $this->assertSame(0, DB::table('billing_coupon_redemptions')->count());
    }

    public function test_turning_the_switch_off_does_not_touch_an_existing_friend_subscription(): void
    {
        $tenantId = $this->createTenant();
        $this->redeemer()->redeem($tenantId, $this->issueCode(), 1);

        $this->app->make(FriendRegistrationSwitch::class)->set(false, 1, 'Closing registration');

        $this->assertSame('active', DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->value('status'));
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('friend', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });
    }

    public function test_redemptions_are_tenant_isolated(): void
    {
        $first = $this->createTenant('First');
        $second = $this->createTenant('Second');
        $this->redeemer()->redeem($first, $this->issueCode(), 1);

        $this->app->make(ManagesTenantContext::class)->runAs($second, function (): void {
            $this->assertSame(0, CouponRedemptionModel::query()->count());
        });
        $this->app->make(ManagesTenantContext::class)->runAs($first, function (): void {
            $this->assertSame(1, CouponRedemptionModel::query()->count());
        });
    }
}
