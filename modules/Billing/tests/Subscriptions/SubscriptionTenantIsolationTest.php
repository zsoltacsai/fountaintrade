<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Subscriptions;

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
        $this->administration()->grantComped($tenantA, 'start', null, $admin->id, 'A');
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
        $foreign->plan_slug = 'start';

        $this->expectException(MissingTenantContext::class);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantA, static fn (): bool => $foreign->save());
    }
}
