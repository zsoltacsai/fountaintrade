<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Http;

use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class SubscriptionOverviewTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    public function test_the_page_is_a_404_while_the_flag_is_off(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->get('/app/billing')->assertNotFound();
    }

    public function test_a_workspace_without_a_subscription_sees_the_empty_state(): void
    {
        $this->enableBilling();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->get('/app/billing')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('billing/Overview')
                ->where('subscription', null));
    }

    public function test_a_workspace_sees_only_its_own_subscription(): void
    {
        $this->enableBilling();
        [$tenantA, $ownerA] = $this->tenantWithMember(SystemRole::Owner, 'Store A');
        [$tenantB] = $this->tenantWithMember(SystemRole::Owner, 'Store B');
        $admin = $this->platformAdmin();
        $this->administration()->grantComped($tenantA, 'starter', null, $admin->id, 'A');
        $this->administration()->grantComped($tenantB, 'friend', null, $admin->id, 'B');
        $this->actAsTenant($tenantA);

        $this->actingAs($ownerA)
            ->get('/app/billing')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('subscription.status', 'active')
                ->where('subscription.billing_mode', 'comped')
                ->where('subscription.plan_name_en', 'Starter')
                ->missing('subscription.plan')
                ->missing('subscription.public_id')
                ->missing('subscription.id')
                ->missing('subscription.tenant_id'));
    }

    public function test_the_tenant_is_never_taken_from_the_request(): void
    {
        $this->enableBilling();
        [$tenantA, $ownerA] = $this->tenantWithMember(SystemRole::Owner, 'Store A');
        [$tenantB] = $this->tenantWithMember(SystemRole::Owner, 'Store B');
        $this->administration()->grantComped($tenantB, 'friend', null, $this->platformAdmin()->id, 'B');
        $this->actAsTenant($tenantA);

        $this->actingAs($ownerA)
            ->get('/app/billing?tenant_id='.$tenantB.'&tenant='.$tenantB)
            ->assertInertia(fn (Assert $page): Assert => $page->where('subscription', null));
    }

    public function test_the_page_carries_the_trial_grace_and_read_only_dates(): void
    {
        $this->enableBilling();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createSubscription($tenantId, SubscriptionStatus::PastDue, BillingMode::Paid, 'starter')
            ->forceFill([
                'trial_ends_at' => '2026-12-20 10:00:00',
                'grace_ends_at' => '2026-12-27 10:00:00',
                'read_only_since' => '2026-12-28 10:00:00',
            ])->save();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->get('/app/billing')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('subscription.status', 'past_due')
                ->where('subscription.billing_mode', 'paid')
                ->has('subscription.trial_ends_at')
                ->has('subscription.grace_ends_at')
                ->has('subscription.read_only_since')
                ->where('subscription.grace_ends_at', fn (string $value): bool => str_starts_with($value, '2026-12-27')));
    }

    public function test_the_dates_are_null_when_the_subscription_has_none(): void
    {
        $this->enableBilling();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->administration()->grantComped($tenantId, 'friend', null, 1, 'Pilot');
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->get('/app/billing')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('subscription.trial_ends_at', null)
                ->where('subscription.grace_ends_at', null)
                ->where('subscription.read_only_since', null));
    }
}
