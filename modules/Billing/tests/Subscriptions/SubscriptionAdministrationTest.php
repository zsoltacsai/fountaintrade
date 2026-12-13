<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Subscriptions;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\Contracts\SubscriptionTenantNotFound;
use FountainTrade\Billing\Models\SubscriptionEvent;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SubscriptionAdministrationTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    public function test_granting_a_comped_plan_creates_the_subscription_and_drives_the_entitlements(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();

        $data = $this->administration()->grantComped($tenantId, 'friend', null, $admin->id, 'Pilot partner');

        $this->assertSame(SubscriptionStatus::Active, $data->status);
        $this->assertSame(BillingMode::Comped, $data->billingMode);
        $this->assertSame('friend', $data->planSlug);
        $this->assertSame($tenantId, $data->tenantId);
        $this->assertSame('friend', $this->app->make(TenantDirectory::class)->find($tenantId)?->summary->planSlug);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->assertSame('friend', $this->app->make(Entitlements::class)->currentPlan()?->slug);
        });

        $entitlement = DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->first();
        $this->assertSame('admin:'.$admin->id, $entitlement->changed_by);
        $this->assertStringStartsWith('billing:subscription:', (string) $entitlement->changed_from);
        $this->assertStringEndsWith(':granted', (string) $entitlement->changed_from);
    }

    public function test_the_grant_is_recorded_in_the_history_and_the_audit_log(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();

        $this->administration()->grantComped($tenantId, 'friend', CarbonImmutable::now()->addMonths(3), $admin->id, 'Pilot partner');

        $event = SubscriptionEvent::withoutTenantScope()->where('tenant_id', $tenantId)->sole();
        $this->assertSame('subscription_granted', $event->event);
        $this->assertNull($event->from_status);
        $this->assertSame(SubscriptionStatus::Active, $event->to_status);
        $this->assertSame('admin:'.$admin->id, $event->source);
        $this->assertSame('Pilot partner', $event->note);

        $audit = DB::table('core_audit_logs')->where('action', 'billing.subscription.granted')->sole();
        $this->assertSame($tenantId, (int) $audit->tenant_id);
        $this->assertSame($admin->id, (int) $audit->actor_id);
        $this->assertSame('billing_subscription', $audit->subject_type);

        $context = json_decode((string) $audit->context, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame('friend', $context['plan']);
        $this->assertSame('Pilot partner', $context['reason']);
        $this->assertNotNull($context['comped_until']);
    }

    public function test_granting_the_same_plan_again_does_not_rewrite_the_entitlements(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();

        $this->administration()->grantComped($tenantId, 'friend', null, $admin->id, 'First');
        $before = DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->first();
        DB::table('core_audit_logs')->where('action', 'plan.changed')->delete();

        $this->administration()->grantComped($tenantId, 'friend', CarbonImmutable::now()->addYear(), $admin->id, 'Extended');

        $after = DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->first();
        $this->assertSame($before->changed_from, $after->changed_from);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'plan.changed')->count());
        $this->assertSame(1, DB::table('billing_subscriptions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(2, DB::table('billing_subscription_events')->where('tenant_id', $tenantId)->count());
    }

    public function test_changing_the_plan_updates_the_entitlements_and_keeps_admin_overrides(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();
        $entitlements = $this->app->make(Entitlements::class);

        $this->administration()->grantComped($tenantId, 'starter', null, $admin->id, 'Trial partner');
        $entitlements->setLimitOverrideForTenant($tenantId, 'users', 99, 'admin:override', 'admin');
        $entitlements->setFeatureOverrideForTenant($tenantId, 'pos.offline', false, 'admin:override', 'admin');

        $this->administration()->grantComped($tenantId, 'business', null, $admin->id, 'Upgrade');

        $this->assertSame('business', $this->app->make(TenantDirectory::class)->find($tenantId)?->summary->planSlug);
        $row = DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->first();
        $this->assertSame(['users' => 99], json_decode((string) $row->limit_overrides, true, 8, JSON_THROW_ON_ERROR));
        $this->assertSame(['pos.offline' => false], json_decode((string) $row->feature_overrides, true, 8, JSON_THROW_ON_ERROR));
    }

    public function test_cancelling_ends_the_subscription_but_leaves_the_entitlements_untouched(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();

        $this->administration()->grantComped($tenantId, 'friend', null, $admin->id, 'Pilot');
        $before = DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->first();

        $data = $this->administration()->cancel($tenantId, $admin->id, 'Pilot ended');

        $this->assertSame(SubscriptionStatus::Canceled, $data->status);
        $this->assertNotNull($data->canceledAt);
        $after = DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->first();
        $this->assertSame($before->plan_id, $after->plan_id);
        $this->assertSame($before->changed_from, $after->changed_from);

        $audit = DB::table('core_audit_logs')->where('action', 'billing.subscription.canceled')->sole();
        $context = json_decode((string) $audit->context, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame('active', $context['previous_status']);
        $this->assertSame('Pilot ended', $context['reason']);
    }

    public function test_a_canceled_subscription_can_be_granted_again(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();

        $first = $this->administration()->grantComped($tenantId, 'friend', null, $admin->id, 'Pilot');
        $this->administration()->cancel($tenantId, $admin->id, 'Ended');
        $again = $this->administration()->grantComped($tenantId, 'business', null, $admin->id, 'Back');

        $this->assertSame($first->publicId, $again->publicId);
        $this->assertSame(SubscriptionStatus::Active, $again->status);
        $this->assertNull($again->canceledAt);
        $this->assertSame('business', $this->app->make(TenantDirectory::class)->find($tenantId)?->summary->planSlug);
        $this->assertSame(['subscription_granted', 'subscription_canceled', 'subscription_granted'], SubscriptionEvent::withoutTenantScope()
            ->where('tenant_id', $tenantId)->orderBy('id')->pluck('event')->all());
    }

    public function test_a_comped_end_in_the_past_is_rejected_and_audited(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();
        $this->administration()->grantComped($tenantId, 'friend', null, $admin->id, 'Pilot');

        try {
            $this->administration()->grantComped($tenantId, 'friend', CarbonImmutable::now()->subDay(), $admin->id, 'Backdated');
            $this->fail('A past comped end must be rejected.');
        } catch (InvalidSubscriptionTransition $exception) {
            $this->assertSame(SubscriptionStatus::Active, $exception->fromStatus);
        }

        $rejected = DB::table('core_audit_logs')->where('action', 'billing.subscription.transition_rejected')->sole();
        $this->assertSame($tenantId, (int) $rejected->tenant_id);
        $this->assertSame($admin->id, (int) $rejected->actor_id);
        $context = json_decode((string) $rejected->context, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame('granted', $context['transition']);
        $this->assertSame('active', $context['from_status']);
        $this->assertSame(1, DB::table('billing_subscription_events')->where('tenant_id', $tenantId)->count());
    }

    public function test_an_invalid_transition_changes_nothing_and_is_audited(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();

        try {
            $this->administration()->cancel($tenantId, $admin->id, 'Nothing to cancel');
            $this->fail('Cancelling without a subscription must be rejected.');
        } catch (InvalidSubscriptionTransition $exception) {
            $this->assertNull($exception->fromStatus);
            $this->assertSame('canceled', $exception->transition);
        }

        $this->assertSame(0, DB::table('billing_subscriptions')->count());
        $rejected = DB::table('core_audit_logs')->where('action', 'billing.subscription.transition_rejected')->sole();
        $this->assertSame($tenantId, (int) $rejected->tenant_id);

        $this->administration()->grantComped($tenantId, 'friend', null, $admin->id, 'Pilot');
        $this->administration()->cancel($tenantId, $admin->id, 'Ended');

        $this->expectException(InvalidSubscriptionTransition::class);

        $this->administration()->cancel($tenantId, $admin->id, 'Twice');
    }

    public function test_unknown_plans_unknown_tenants_and_past_expiry_are_refused(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();

        try {
            $this->administration()->grantComped($tenantId, 'nonexistent', null, $admin->id, 'Reason');
            $this->fail('An unknown plan must be refused.');
        } catch (PlanNotFound) {
            $this->assertSame(0, DB::table('billing_subscriptions')->count());
        }

        try {
            $this->administration()->grantComped($tenantId, 'friend', CarbonImmutable::now()->subDay(), $admin->id, 'Reason');
            $this->fail('A comp that already ended must be refused.');
        } catch (InvalidSubscriptionTransition) {
            $this->assertDatabaseEmpty('billing_subscriptions');
        }

        $this->expectException(SubscriptionTenantNotFound::class);

        $this->administration()->grantComped(999999, 'friend', null, $admin->id, 'Reason');
    }

    public function test_the_summary_reads_only_the_requested_tenants(): void
    {
        $first = $this->createTenant('First');
        $second = $this->createTenant('Second');
        $third = $this->createTenant('Third');
        $admin = $this->platformAdmin();

        $this->administration()->grantComped($first, 'friend', null, $admin->id, 'A');
        $this->administration()->grantComped($second, 'starter', null, $admin->id, 'B');

        $summary = $this->app->make(SubscriptionSummary::class);

        $this->assertSame('friend', $summary->forTenant($first)?->planSlug);
        $this->assertNull($summary->forTenant($third));
        $this->assertSame([$second], array_keys($summary->forTenants([$second, $third])));
        $this->assertSame([], $summary->forTenants([]));
    }

    public function test_subscription_events_are_append_only(): void
    {
        $tenantId = $this->createTenant();
        $admin = $this->platformAdmin();
        $this->administration()->grantComped($tenantId, 'friend', null, $admin->id, 'Pilot');

        $event = SubscriptionEvent::withoutTenantScope()->where('tenant_id', $tenantId)->sole();

        $this->expectException(\LogicException::class);

        $event->update(['note' => 'rewritten']);
    }

    public function test_accounting_rows_block_the_physical_deletion_of_the_tenant(): void
    {
        $tenantId = $this->createTenant();
        $this->administration()->grantComped($tenantId, 'friend', null, $this->platformAdmin()->id, 'Pilot');

        $this->expectException(QueryException::class);

        DB::table('tenants')->where('id', $tenantId)->delete();
    }
}
