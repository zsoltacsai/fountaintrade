<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SubscriptionOverviewController
{
    public function __construct(
        private TenantContext $tenant,
        private SubscriptionSummary $summaries,
        private PlanRepository $plans,
        private FeatureFlags $features,
    ) {}

    public function __invoke(Request $request): Response
    {
        Gate::authorize('billing.subscription.view');

        $subscription = $this->summaries->forTenant((int) $this->tenant->currentTenantId());
        $plan = $subscription instanceof SubscriptionData ? $this->plans->find($subscription->planSlug) : null;

        return Inertia::render('billing/Overview', [
            'checkout_return' => $request->query('checkout') === 'return',
            'can_redeem' => $this->features->active('billing.coupons') && Gate::allows('billing.subscription.manage'),
            'subscription' => $subscription instanceof SubscriptionData ? [
                'status' => $subscription->status->value,
                'billing_mode' => $subscription->billingMode->value,
                'plan_name_hu' => $plan->nameHu ?? $subscription->planSlug,
                'plan_name_en' => $plan->nameEn ?? $subscription->planSlug,
                'comped_until' => $subscription->compedUntil?->toIso8601String(),
                'canceled_at' => $subscription->canceledAt?->toIso8601String(),
                'trial_ends_at' => $subscription->trialEndsAt?->toIso8601String(),
                'grace_ends_at' => $subscription->graceEndsAt?->toIso8601String(),
                'read_only_since' => $subscription->readOnlySince?->toIso8601String(),
            ] : null,
        ]);
    }
}
