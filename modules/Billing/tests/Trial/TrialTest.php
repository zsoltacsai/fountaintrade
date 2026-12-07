<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Trial;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Lifecycle\LifecycleRunner;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Events\TenantCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TrialTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['billing.identity_key' => 'test-identity-key']);
        $this->enableBilling();
        $this->enableFeature('billing.trial');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function newTenant(string $taxNumber, string $email): array
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createProfile($tenantId, $taxNumber, $email);

        event(new TenantCreated($tenantId, $owner->id, 'HU', CarbonImmutable::now()));

        return [$tenantId, $owner->id];
    }

    private function subscription(int $tenantId): ?Subscription
    {
        return Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->first();
    }

    public function test_a_new_tenant_gets_a_fourteen_day_business_trial(): void
    {
        [$tenantId, $ownerId] = $this->newTenant('12345678-2-42', 'owner@example.test');

        $subscription = $this->subscription($tenantId);
        $this->assertNotNull($subscription);
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertSame(BillingMode::Trial, $subscription->billing_mode);
        $this->assertSame('business', $subscription->plan_slug);
        $this->assertEqualsWithDelta(CarbonImmutable::now()->addDays(14)->timestamp, $subscription->trial_ends_at?->timestamp, 5);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('business', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });

        $audit = DB::table('core_audit_logs')->where('action', 'billing.trial.started')->sole();
        $this->assertSame($tenantId, (int) $audit->tenant_id);
        $this->assertSame(1, DB::table('core_notifications')->where('tenant_id', $tenantId)->where('notifiable_id', $ownerId)->where('data', 'like', '%trial_started%')->count());
    }

    public function test_no_trial_starts_while_the_flag_is_off(): void
    {
        $this->disableFeature('billing.trial');

        [$tenantId] = $this->newTenant('11111111-2-42', 'off@example.test');

        $this->assertNull($this->subscription($tenantId));
        $this->assertSame(0, DB::table('billing_trial_claims')->count());
    }

    public function test_no_trial_starts_without_the_identity_key(): void
    {
        config(['billing.identity_key' => null]);

        [$tenantId] = $this->newTenant('22222222-2-42', 'nokey@example.test');

        $this->assertNull($this->subscription($tenantId));
        $this->assertSame(0, DB::table('billing_trial_claims')->count());
    }

    public function test_the_claims_hold_only_keyed_hashes(): void
    {
        $this->newTenant('12345678-2-42', 'Owner@Example.test');

        $rows = DB::table('billing_trial_claims')->get();
        $this->assertCount(3, $rows);

        $dump = json_encode($rows, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('12345678', $dump);
        $this->assertStringNotContainsString('example.test', strtolower($dump));
        $this->assertSame(hash_hmac('sha256', 'tax|12345678242', 'test-identity-key'), $rows->firstWhere('kind', 'tax')->identity_hash);
        $this->assertSame(hash_hmac('sha256', 'email|owner@example.test', 'test-identity-key'), $rows->where('kind', 'email')->first()->identity_hash);
    }

    public function test_the_same_tax_number_or_email_cannot_start_a_second_trial(): void
    {
        [$first] = $this->newTenant('12345678-2-42', 'first@example.test');

        [$sameTax] = $this->newTenant('12345678242', 'other@example.test');
        [$sameEmail] = $this->newTenant('87654321-2-42', 'FIRST@example.test');
        [$fresh] = $this->newTenant('99999999-2-42', 'fresh@example.test');

        $this->assertNotNull($this->subscription($first));
        $this->assertNull($this->subscription($sameTax));
        $this->assertNull($this->subscription($sameEmail));
        $this->assertNotNull($this->subscription($fresh));

        $denied = DB::table('core_audit_logs')->where('action', 'billing.trial.denied')->get();
        $this->assertCount(2, $denied);

        foreach ($denied as $row) {
            $this->assertNotSame($first, json_decode((string) $row->context, true, 512, JSON_THROW_ON_ERROR)['tenant_id'] ?? null);
            $this->assertStringContainsString('already_used', (string) $row->context);
        }
    }

    public function test_the_trial_does_not_start_over_an_existing_subscription(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createProfile($tenantId, '55555555-2-42', 'friend@example.test');
        $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Comped, 'friend');

        event(new TenantCreated($tenantId, $owner->id, 'HU', CarbonImmutable::now()));

        $this->assertSame('friend', $this->subscription($tenantId)?->plan_slug);
        $this->assertSame(0, DB::table('billing_trial_claims')->count());
    }

    public function test_the_scheduler_reminds_once_and_expires_the_trial_once(): void
    {
        [$tenantId, $ownerId] = $this->newTenant('12345678-2-42', 'owner@example.test');
        $runner = $this->app->make(LifecycleRunner::class);

        $this->assertSame(0, $runner->run(CarbonImmutable::now()->addDays(5))['reminders']);

        $this->assertSame(1, $runner->run(CarbonImmutable::now()->addDays(12))['reminders']);
        $this->assertSame(0, $runner->run(CarbonImmutable::now()->addDays(12))['reminders']);
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $ownerId)->where('data', 'like', '%trial_ending%')->count());

        $first = $runner->run(CarbonImmutable::now()->addDays(15));
        $second = $runner->run(CarbonImmutable::now()->addDays(15));

        $this->assertSame(1, $first['trials_expired']);
        $this->assertSame(0, $second['trials_expired']);
        $this->assertSame(SubscriptionStatus::Suspended, $this->subscription($tenantId)?->status);
        $this->assertSame(1, DB::table('billing_subscription_events')->where('tenant_id', $tenantId)->where('event', 'subscription_trial_expired')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.trial.expired')->count());
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $ownerId)->where('data', 'like', '%trial_expired%')->count());
    }

    public function test_the_banner_shows_the_trial_to_the_workspace(): void
    {
        [$tenantId, $ownerId] = $this->newTenant('12345678-2-42', 'owner@example.test');
        $this->actAsTenant($tenantId);

        $this->actingAs(User::query()->findOrFail($ownerId))
            ->get('/app/billing')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('billing_banner.kind', 'trial')
                ->where('subscription.status', 'trialing')
                ->where('subscription.billing_mode', 'trial'));
    }
}
