<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Coupons;

use App\Models\User;
use FountainTrade\Billing\Coupons\FriendRegistrationSwitch;
use FountainTrade\Billing\Models\Coupon;
use FountainTrade\Billing\Models\CouponCode as CouponCodeModel;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class CouponHttpTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableBilling();
        $this->admin = $this->platformAdmin();
    }

    public function test_every_coupon_route_is_a_404_while_the_coupon_flag_is_off(): void
    {
        $this->actingAs($this->admin)->get('/admin/billing/coupons')->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/billing/coupons', [])->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/billing/settings/friend-registration', [])->assertNotFound();

        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->post('/app/billing/redeem', ['code' => 'x'])->assertNotFound();
    }

    public function test_only_a_platform_admin_can_use_the_coupon_pages(): void
    {
        $this->enableFeature('billing.coupons');
        $plain = User::factory()->create();

        $this->actingAs($plain)->get('/admin/billing/coupons')->assertForbidden();
        $this->actingAs($plain)->post('/admin/billing/coupons', [])->assertForbidden();
        $this->actingAs($plain)->post('/admin/billing/settings/friend-registration', [])->assertForbidden();
    }

    public function test_the_admin_issues_codes_and_sees_the_raw_codes_exactly_once(): void
    {
        $this->enableFeature('billing.coupons');

        $response = $this->actingAs($this->admin)->post('/admin/billing/coupons', [
            'name' => 'Pilot partners',
            'plan' => 'friend',
            'months' => 12,
            'issued_to' => 'Pilot Kft.',
            'count' => 3,
            'reason' => 'Pilot onboarding',
        ]);

        $coupon = Coupon::query()->sole();
        $response->assertRedirect('/admin/billing/coupons/'.$coupon->id);
        $this->assertSame(3, CouponCodeModel::query()->count());

        $this->actingAs($this->admin)
            ->get('/admin/billing/coupons/'.$coupon->id)
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/billing/CouponShow')
                ->has('new_codes', 3)
                ->has('codes', 3)
                ->where('codes.0.status', 'available'));

        $this->actingAs($this->admin)
            ->get('/admin/billing/coupons/'.$coupon->id)
            ->assertInertia(fn (Assert $page): Assert => $page->where('new_codes', null));

        $audit = DB::table('core_audit_logs')->where('action', 'billing.coupon.created')->sole();
        $this->assertNull($audit->tenant_id);
        $this->assertSame($this->admin->id, (int) $audit->actor_id);
    }

    public function test_the_issue_form_is_validated(): void
    {
        $this->enableFeature('billing.coupons');

        $this->actingAs($this->admin)
            ->postJson('/admin/billing/coupons', ['plan' => 'nope', 'count' => 0, 'expires_at' => now()->subDay()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'plan', 'count', 'reason', 'expires_at']);

        $this->assertSame(0, Coupon::query()->count());
    }

    public function test_the_admin_can_revoke_a_code_and_a_coupon_with_a_reason(): void
    {
        $this->enableCoupons();
        $this->issueCode();
        $code = CouponCodeModel::query()->sole();

        $this->actingAs($this->admin)->postJson('/admin/billing/coupon-codes/'.$code->id.'/revoke', [])->assertUnprocessable();
        $this->actingAs($this->admin)->post('/admin/billing/coupon-codes/'.$code->id.'/revoke', ['reason' => 'Lost'])->assertRedirect();
        $this->actingAs($this->admin)->post('/admin/billing/coupons/'.$code->coupon_id.'/deactivate', ['reason' => 'Batch withdrawn'])->assertRedirect();

        $this->assertNotNull($code->fresh()?->revoked_at);
        $this->assertFalse(Coupon::query()->sole()->is_active);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.coupon.code_revoked')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.coupon.deactivated')->count());
    }

    public function test_the_friend_switch_needs_a_reason_and_is_audited(): void
    {
        $this->enableFeature('billing.coupons');
        $switch = $this->app->make(FriendRegistrationSwitch::class);

        $this->assertFalse($switch->enabled());

        $this->actingAs($this->admin)->postJson('/admin/billing/settings/friend-registration', ['enabled' => true])->assertUnprocessable();
        $this->actingAs($this->admin)->post('/admin/billing/settings/friend-registration', ['enabled' => true, 'reason' => 'Pilot launch'])->assertRedirect();

        $this->assertTrue($switch->enabled());
        $audit = DB::table('core_audit_logs')->where('action', 'billing.setting.changed')->sole();
        $this->assertNull($audit->tenant_id);
    }

    public function test_an_owner_redeems_a_code_over_http_and_a_bad_code_gets_the_uniform_error(): void
    {
        $this->enableCoupons();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $code = $this->issueCode();

        $this->actingAs($owner)->from('/app/billing')->post('/app/billing/redeem', ['code' => 'AAAA-BBBB-CCCC-DDDD'])
            ->assertRedirect('/app/billing')
            ->assertSessionHasErrors(['code' => __('billing::coupons.errors.rejected')]);

        $this->actingAs($owner)->post('/app/billing/redeem', ['code' => $code])
            ->assertRedirect('/app/billing')
            ->assertSessionHas('status', 'billing-coupon-redeemed');

        $this->assertSame('friend', DB::table('core_plans')->where('id', DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->value('plan_id'))->value('slug'));

        $this->actingAs($owner)->get('/app/billing')
            ->assertInertia(fn (Assert $page): Assert => $page->where('can_redeem', true)->where('subscription.status', 'active'));
    }

    public function test_only_the_owner_may_redeem(): void
    {
        $this->enableCoupons();
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post('/app/billing/redeem', ['code' => $this->issueCode()])->assertForbidden();
        $this->assertSame(0, DB::table('billing_subscriptions')->count());
        $this->actingAs($manager)->get('/app/billing')->assertInertia(fn (Assert $page): Assert => $page->where('can_redeem', false));
    }

    public function test_redemption_attempts_are_rate_limited(): void
    {
        $this->enableCoupons();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        foreach (range(1, 5) as $attempt) {
            $this->actingAs($owner)->post('/app/billing/redeem', ['code' => 'AAAA-BBBB-CCCC-DDD'.$attempt])->assertRedirect();
        }

        $this->actingAs($owner)->post('/app/billing/redeem', ['code' => 'AAAA-BBBB-CCCC-DDD6'])->assertStatus(429);
    }
}
