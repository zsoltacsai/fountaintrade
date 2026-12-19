<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\PriceChange\PriceChangeOverview;
use FountainTrade\Billing\Subscriptions\SubscriptionChanges;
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
        private SubscriptionChanges $changes,
        private PriceChangeOverview $priceChanges,
    ) {}

    public function __invoke(Request $request): Response
    {
        Gate::authorize('billing.subscription.view');

        $tenantId = (int) $this->tenant->currentTenantId();
        $subscription = $this->summaries->forTenant($tenantId);
        $changes = $this->changes->overview($tenantId);
        $manages = Gate::allows('billing.subscription.manage');
        $plan = $subscription instanceof SubscriptionData ? $this->plans->find($subscription->planSlug) : null;

        return Inertia::render('billing/Overview', [
            'checkout_return' => $request->query('checkout') === 'return',
            'cancellation' => [
                'scheduled' => $changes['cancellation_scheduled'],
                'effective_at' => $changes['cancellation_effective_at'],
                'can_cancel' => $manages && $changes['can_cancel'],
                'can_withdraw' => $manages && $changes['can_withdraw'],
            ],
            'price_change' => $this->priceChanges->pending($tenantId, app()->getLocale()),
            'can_change_plan' => $manages && $changes['can_change'] && $this->features->active('billing.checkout'),
            'can_portal' => $manages && $changes['can_portal'] && $this->features->active('billing.checkout'),
            'invoices_enabled' => $this->features->active('billing.platform-invoicing'),
            'referrals_enabled' => $this->features->active('billing.referrals'),
            'can_redeem' => $this->features->active('billing.coupons') && $manages,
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
