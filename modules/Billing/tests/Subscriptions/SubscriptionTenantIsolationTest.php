<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Subscriptions;

use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionEvent;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SubscriptionTenantIsolationTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    public function test_a_tenant_context_only_sees_its_own_subscription_and_history(): void
    {
        $tenantA = $this->createTenant('Store A');
        $tenantB = $this->createTenant('Store B');
        $admin = $this->platformAdmin();
        $this->administration()->grantComped($tenantA, 'starter', null, $admin->id, 'A');
        $this->administration()->grantComped($tenantB, 'friend', null, $admin->id, 'B');

        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($tenantA, function () use ($tenantA): void {
            $this->assertSame([$tenantA], Subscription::query()->pluck('tenant_id')->all());
            $this->assertSame([$tenantA], SubscriptionEvent::query()->pluck('tenant_id')->all());
        });

        $context->runAs($tenantB, function () use ($tenantB): void {
            $this->assertSame(['friend'], Subscription::query()->pluck('plan_slug')->all());
            $this->assertSame([$tenantB], SubscriptionEvent::query()->pluck('tenant_id')->all());
        });
    }

    public function test_reading_without_a_tenant_context_is_refused(): void
    {
        $this->expectException(MissingTenantContext::class);

        Subscription::query()->get();
    }

    public function test_a_foreign_subscription_cannot_be_changed_from_another_tenant_context(): void
    {
        $tenantA = $this->createTenant('Store A');
        $tenantB = $this->createTenant('Store B');
        $this->administration()->grantComped($tenantB, 'friend', null, $this->platformAdmin()->id, 'B');

        $foreign = Subscription::withoutTenantScope()->where('tenant_id', $tenantB)->sole();
        $foreign->plan_slug = 'starter';

        $this->expectException(MissingTenantContext::class);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantA, static fn (): bool => $foreign->save());
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function tenantsWithProviderLinks(): array
    {
        $tenantA = $this->createTenant('Store A');
        $tenantB = $this->createTenant('Store B');
        $context = $this->app->make(ManagesTenantContext::class);

        foreach ([$tenantA => 'sub_a', $tenantB => 'sub_b'] as $tenantId => $ref) {
            $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid);
            $context->runAs($tenantId, static fn (): ProviderSubscription => ProviderSubscription::query()->create([
                'subscription_id' => $subscription->id,
                'provider' => 'fake',
                'provider_subscription_ref' => $ref,
                'provider_status' => 'active',
            ]));
        }

        return [$tenantA, $tenantB];
    }

    public function test_a_tenant_context_only_sees_its_own_provider_link(): void
    {
        [$tenantA, $tenantB] = $this->tenantsWithProviderLinks();
        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($tenantA, function () use ($tenantA): void {
            $this->assertSame(['sub_a'], ProviderSubscription::query()->pluck('provider_subscription_ref')->all());
            $this->assertSame([$tenantA], ProviderSubscription::query()->pluck('tenant_id')->all());
        });

        $context->runAs($tenantB, function (): void {
            $this->assertSame(['sub_b'], ProviderSubscription::query()->pluck('provider_subscription_ref')->all());
        });
    }

    public function test_reading_a_provider_link_without_a_tenant_context_is_refused(): void
    {
        $this->tenantsWithProviderLinks();

        $this->expectException(MissingTenantContext::class);

        ProviderSubscription::query()->get();
    }

    public function test_a_foreign_provider_link_cannot_be_changed_from_another_tenant_context(): void
    {
        [$tenantA, $tenantB] = $this->tenantsWithProviderLinks();
        $foreign = ProviderSubscription::withoutTenantScope()->where('tenant_id', $tenantB)->sole();
        $foreign->provider_status = 'canceled';

        $this->expectException(MissingTenantContext::class);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantA, static fn (): bool => $foreign->save());
    }

    public function test_a_provider_link_cannot_be_created_for_another_tenant(): void
    {
        [$tenantA, $tenantB] = $this->tenantsWithProviderLinks();
        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $tenantB)->sole();

        $this->expectException(MissingTenantContext::class);

        $link = new ProviderSubscription([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => 'sub_x',
            'provider_status' => 'active',
        ]);
        $link->forceFill(['tenant_id' => $tenantB]);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantA, static fn (): bool => $link->save());
    }
}
