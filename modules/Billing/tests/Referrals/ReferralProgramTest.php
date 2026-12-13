<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Referrals;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Lifecycle\BillingDataPurger;
use FountainTrade\Billing\Models\Referral;
use FountainTrade\Billing\Models\ReferralLink;
use FountainTrade\Billing\Referrals\ReferralProgram;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ReferralProgramTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableBilling();
        $this->enableFeature('billing.referrals');
    }

    private function program(): ReferralProgram
    {
        return $this->app->make(ReferralProgram::class);
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function workspace(string $name, ?string $taxNumber, bool $paying = false): array
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, $name);
        $this->createProfile($tenantId, $taxNumber, strtolower(str_replace(' ', '', $name)).'@example.test');
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['company_type' => 'company', 'vat_status' => 'general']);
        $this->actAsTenant($tenantId);
        $this->createSubscription($tenantId, SubscriptionStatus::Active, $paying ? BillingMode::Paid : BillingMode::Trial, 'starter');

        return [$tenantId, $owner];
    }

    public function test_every_tenant_gets_one_stable_lowercase_code_and_nothing_exists_while_the_flag_is_off(): void
    {
        [$tenantId] = $this->workspace('Referrer', '11111111-2-42', true);

        $link = $this->program()->linkFor($tenantId);
        $this->assertInstanceOf(ReferralLink::class, $link);
        $this->assertSame(12, strlen($link->code));
        $this->assertSame(strtolower($link->code), $link->code);
        $this->assertSame($link->code, $this->program()->linkFor($tenantId)?->code);
        $this->assertSame(1, ReferralLink::query()->count());

        $this->disableFeature('billing.referrals');
        $this->assertNull($this->program()->linkFor($tenantId + 1));
        $this->assertSame('unavailable', $this->program()->attribute($tenantId, $link->code, null));
        $this->assertNull($this->program()->qualify($tenantId));
    }

    public function test_attribution_rejects_invalid_own_paying_and_repeated_codes(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', '22222222-2-42');
        [$payingId] = $this->workspace('Paying', '33333333-2-42', true);
        $code = $this->program()->linkFor($referrerId)->code;

        $this->assertSame('invalid_code', $this->program()->attribute($refereeId, 'nope', null));
        $this->assertSame('invalid_code', $this->program()->attribute($referrerId, $code, null));
        $this->assertSame('already_paying', $this->program()->attribute($payingId, $code, null));
        $this->assertSame('attributed', $this->program()->attribute($refereeId, strtoupper($code), 7));
        $this->assertSame('already_attributed', $this->program()->attribute($refereeId, $code, 7));

        $referral = Referral::query()->sole();
        $this->assertSame([$referrerId, $refereeId, Referral::ATTRIBUTED], [$referral->referrer_tenant_id, $referral->referee_tenant_id, $referral->status]);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.referral.attributed')->count());
    }

    public function test_a_referral_with_distinct_tax_numbers_qualifies_with_pending_rewards_only(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', '22222222-2-42');
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);

        $referral = $this->program()->qualify($refereeId);

        $this->assertSame(Referral::QUALIFIED, $referral?->status);
        $this->assertSame([Referral::REWARD_PENDING, Referral::REWARD_PENDING], [$referral->referrer_reward, $referral->referee_reward]);
        $this->assertNotNull($referral->qualified_at);
        $this->assertNull($this->program()->qualify($refereeId));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.referral.qualified')->count());
    }

    public function test_the_same_company_is_rejected_by_the_tax_number_prefix(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', '11111111-1-13');
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);

        $referral = $this->program()->qualify($refereeId);

        $this->assertSame([Referral::REJECTED, 'same_tax_number', Referral::REWARD_NONE], [$referral?->status, $referral?->reject_reason, $referral?->referrer_reward]);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.referral.rejected')->count());
    }

    public function test_a_missing_tax_number_goes_to_review_and_the_command_requalifies_it(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', null);
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);

        $this->assertSame(Referral::REVIEW, $this->program()->qualify($refereeId)?->status);
        $this->assertSame(Referral::REWARD_NONE, Referral::query()->sole()->referrer_reward);

        DB::table('core_tenant_profiles')->where('tenant_id', $refereeId)->update(['tax_number' => '22222222-2-42']);
        $this->assertNull($this->program()->qualify($refereeId));
        $this->assertSame(Referral::REVIEW, Referral::query()->sole()->status);
        $this->assertSame(0, Artisan::call('ft:billing:referrals:review', ['--requalify' => true]));

        $this->assertSame(Referral::QUALIFIED, Referral::query()->sole()->status);
    }

    public function test_a_comped_workspace_cannot_refer_and_its_old_code_stops_working(): void
    {
        [$comped] = $this->workspace('Friend', '11111111-2-42');
        DB::table('billing_subscriptions')->where('tenant_id', $comped)->update(['billing_mode' => BillingMode::Comped->value]);
        [$refereeId] = $this->workspace('Referee', '22222222-2-42');

        $this->assertNull($this->program()->linkFor($comped));

        $link = ReferralLink::query()->create(['tenant_id' => $comped, 'code' => 'oldcode12345', 'is_active' => true]);
        $this->assertSame('invalid_code', $this->program()->attribute($refereeId, $link->code, null));
    }

    public function test_a_referrer_who_does_not_pay_yet_gets_no_reward_until_the_review_is_requalified(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42');
        [$refereeId] = $this->workspace('Referee', '22222222-2-42');
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);

        $referral = $this->program()->qualify($refereeId);

        $this->assertSame([Referral::REVIEW, 'referrer_not_paying', Referral::REWARD_NONE], [$referral?->status, $referral?->reject_reason, $referral?->referrer_reward]);

        DB::table('billing_subscriptions')->where('tenant_id', $referrerId)->update(['billing_mode' => BillingMode::Paid->value]);
        $this->assertSame(0, Artisan::call('ft:billing:referrals:review', ['--requalify' => true]));

        $qualified = Referral::query()->sole();
        $this->assertSame([Referral::QUALIFIED, Referral::REWARD_PENDING, Referral::REWARD_PENDING], [$qualified->status, $qualified->referrer_reward, $qualified->referee_reward]);
    }

    public function test_a_referrer_earns_at_most_twelve_monthly_credits_but_the_referee_still_gets_one(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        $code = $this->program()->linkFor($referrerId)->code;

        foreach (range(1, 13) as $index) {
            [$refereeId] = $this->workspace('Referee '.$index, sprintf('%08d-2-42', 20000000 + $index));
            $this->program()->attribute($refereeId, $code, null);
            $this->program()->qualify($refereeId);
        }

        $this->assertSame(12, Referral::query()->where('referrer_reward', Referral::REWARD_PENDING)->count());
        $thirteenth = Referral::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame([Referral::QUALIFIED, Referral::REWARD_CAPPED, Referral::REWARD_PENDING], [$thirteenth->status, $thirteenth->referrer_reward, $thirteenth->referee_reward]);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function reviewWindows(): array
    {
        return [
            'day 89' => [89 * 86400, Referral::QUALIFIED],
            'exactly day 90' => [90 * 86400, Referral::QUALIFIED],
            'one second after day 90' => [90 * 86400 + 1, Referral::REJECTED],
        ];
    }

    #[DataProvider('reviewWindows')]
    public function test_a_review_expires_ninety_days_after_the_first_successful_payment_in_utc(int $afterSeconds, string $expected): void
    {
        $paidAt = CarbonImmutable::parse('2027-03-27 23:30:00', 'Europe/Budapest');
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', null);
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);
        $this->travelTo($paidAt->addHours(5));
        $this->program()->qualify($refereeId, false, $paidAt);
        DB::table('core_tenant_profiles')->where('tenant_id', $refereeId)->update(['tax_number' => '22222222-2-42']);

        $review = Referral::query()->sole();
        $this->assertSame(Referral::REVIEW, $review->status);
        $this->assertSame('2027-06-25 22:30:00', $this->program()->reviewDeadline($review)?->format('Y-m-d H:i:s'));

        $this->travelTo($paidAt->addSeconds($afterSeconds));
        $this->assertSame(0, Artisan::call('ft:billing:referrals:review', ['--requalify' => true]));

        $result = Referral::query()->sole();
        $this->assertSame($expected, $result->status);
        $this->assertSame($expected === Referral::REJECTED ? 'review_expired' : null, $result->reject_reason);
    }

    public function test_a_review_without_a_recorded_payment_never_expires(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', null);
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);
        Referral::query()->update(['status' => Referral::REVIEW, 'reject_reason' => 'tax_number_missing', 'created_at' => now()->subDays(400)]);

        $this->assertNull($this->program()->reviewDeadline(Referral::query()->sole()));
        $this->assertSame(Referral::REVIEW, $this->program()->qualify($refereeId, true)?->status);
    }

    public function test_the_twelve_month_cap_is_counted_under_a_row_lock_on_the_referrer_inside_a_transaction(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        $code = $this->program()->linkFor($referrerId)->code;
        [$refereeId] = $this->workspace('Referee', '22222222-2-42');
        $this->program()->attribute($refereeId, $code, null);

        $locks = [];
        DB::listen(static function ($query) use (&$locks): void {
            if (str_contains(strtolower($query->sql), 'for update') && str_contains($query->sql, 'billing_referral_links')) {
                $locks[] = [$query->bindings, DB::transactionLevel()];
            }
        });

        $baseLevel = DB::transactionLevel();
        $this->program()->qualify($refereeId);

        $this->assertCount(1, $locks);
        $this->assertContains($referrerId, $locks[0][0]);
        $this->assertGreaterThan($baseLevel, $locks[0][1]);
        $this->expectException(UniqueConstraintViolationException::class);
        ReferralLink::query()->create(['tenant_id' => $referrerId, 'code' => 'secondlink12', 'is_active' => true]);
    }

    public function test_the_credit_command_marks_a_pending_reward_once_and_the_credit_counts_toward_the_cap(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', '22222222-2-42');
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);
        $this->program()->qualify($refereeId);
        $id = (string) Referral::query()->sole()->id;

        $this->assertSame(2, Artisan::call('ft:billing:referrals:credit', ['referral' => $id]));
        $this->assertSame(0, Artisan::call('ft:billing:referrals:credit', ['referral' => $id, '--party' => 'referrer', '--note' => 'Invoice credit FT-1']));
        $this->assertSame(1, Artisan::call('ft:billing:referrals:credit', ['referral' => $id, '--party' => 'referrer', '--note' => 'Again']));

        $referral = Referral::query()->sole();
        $this->assertSame([Referral::REWARD_CREDITED, Referral::REWARD_PENDING], [$referral->referrer_reward, $referral->referee_reward]);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.referral.reward_credited')->count());
    }

    public function test_the_referral_page_shows_the_own_code_and_the_code_form_attributes(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId, $referee] = $this->workspace('Referee', '22222222-2-42');
        $code = $this->program()->linkFor($referrerId)->code;
        $this->actAsTenant($refereeId);

        $this->actingAs($referee)->get('/app/billing/referrals')->assertInertia(fn (Assert $page): Assert => $page
            ->component('billing/Referrals')
            ->where('can_attribute', true)
            ->where('counts.attributed', 0)
            ->has('code'));

        $this->actingAs($referee)->post('/app/billing/referrals', ['code' => 'wrong'])->assertSessionHasErrors('code');
        $this->actingAs($referee)->post('/app/billing/referrals', ['code' => $code])->assertRedirect('/app/billing/referrals');
        $this->assertSame(1, Referral::query()->count());
    }

    public function test_the_referral_routes_are_a_404_while_the_flag_is_off(): void
    {
        [$tenantId, $owner] = $this->workspace('Referrer', '11111111-2-42', true);
        $this->actAsTenant($tenantId);
        $this->disableFeature('billing.referrals');

        $this->actingAs($owner)->get('/app/billing/referrals')->assertNotFound();
        $this->actingAs($owner)->post('/app/billing/referrals', ['code' => 'x'])->assertNotFound();
    }

    public function test_the_referral_data_of_a_tenant_is_removed_with_its_billing_data(): void
    {
        [$referrerId] = $this->workspace('Referrer', '11111111-2-42', true);
        [$refereeId] = $this->workspace('Referee', '22222222-2-42');
        [$otherId] = $this->workspace('Other', '44444444-2-42');
        $this->program()->attribute($refereeId, $this->program()->linkFor($referrerId)->code, null);
        $this->program()->linkFor($otherId);

        $this->app->make(BillingDataPurger::class)->purge($refereeId);

        $this->assertSame(0, Referral::query()->count());
        $this->assertSame(2, ReferralLink::query()->count());
    }
}
