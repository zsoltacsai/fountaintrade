<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers\Admin;

use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\ProviderCancellationFailed;
use FountainTrade\Billing\Contracts\SubscriptionAdministration;
use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\Contracts\SubscriptionTenantNotFound;
use FountainTrade\Billing\Http\Requests\CancelSubscriptionRequest;
use FountainTrade\Billing\Http\Requests\GrantCompedSubscriptionRequest;
use FountainTrade\Billing\Http\Requests\ReasonRequest;
use FountainTrade\Billing\Models\SubscriptionEvent;
use FountainTrade\Billing\Subscriptions\EntitlementDrift;
use FountainTrade\Billing\Subscriptions\EntitlementDriftReport;
use FountainTrade\Billing\Subscriptions\PlatformBillingQueries;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class SubscriptionController
{
    public function __construct(
        private TenantDirectory $directory,
        private SubscriptionSummary $summaries,
        private SubscriptionAdministration $administration,
        private PlatformBillingQueries $queries,
        private EntitlementDrift $drift,
        private PlanRepository $plans,
        private FeatureFlags $features,
    ) {}

    public function index(Request $request): Response
    {
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $page = $this->directory->paginate($search, null);
        $subscriptions = $this->summaries->forTenants(array_map(
            static fn (TenantSummary $tenant): int => $tenant->id,
            $page->items,
        ));

        return Inertia::render('admin/billing/Index', [
            'tenants' => [
                'data' => array_map(fn (TenantSummary $tenant): array => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'plan' => $tenant->planSlug,
                    'plan_name' => $tenant->planName,
                    'subscription' => isset($subscriptions[$tenant->id]) ? self::subscription($subscriptions[$tenant->id]) : null,
                    'drift' => $this->drift->check($subscriptions[$tenant->id] ?? null, $tenant->planSlug) instanceof EntitlementDriftReport,
                ], $page->items),
                'total' => $page->total,
                'current_page' => $page->currentPage,
                'last_page' => $page->lastPage,
                'prev_page_url' => $page->previousUrl,
                'next_page_url' => $page->nextUrl,
            ],
            'filters' => ['search' => $search],
            'coupons_enabled' => $this->features->active('billing.coupons'),
            'payments_enabled' => $this->features->active('billing.checkout'),
        ]);
    }

    public function show(string $tenant): Response
    {
        $tenantId = (int) $tenant;
        $detail = $this->directory->find($tenantId) ?? throw new NotFoundHttpException;
        $subscription = $this->summaries->forTenant($tenantId);
        $drift = $this->drift->check($subscription, $detail->summary->planSlug, $detail->addons);

        return Inertia::render('admin/billing/Show', [
            'enforcement' => $this->features->active('billing.enforcement'),
            'tenant' => [
                'id' => $detail->summary->id,
                'name' => $detail->summary->name,
                'slug' => $detail->summary->slug,
                'plan' => $detail->summary->planSlug,
                'plan_name' => $detail->summary->planName,
                'addons' => $detail->addons,
            ],
            'subscription' => $subscription instanceof SubscriptionData ? self::subscription($subscription) : null,
            'drift' => $drift instanceof EntitlementDriftReport ? [
                'expected_plan' => $drift->expected->planSlug,
                'expected_addons' => $drift->expected->addons,
                'actual_plan' => $drift->actual?->planSlug,
                'actual_addons' => $drift->actual->addons ?? [],
            ] : null,
            'events' => array_map(static fn (SubscriptionEvent $event): array => [
                'id' => $event->id,
                'event' => $event->event,
                'from_status' => $event->from_status?->value,
                'to_status' => $event->to_status->value,
                'billing_mode' => $event->billing_mode->value,
                'plan_slug' => $event->plan_slug,
                'source' => $event->source,
                'note' => $event->note,
                'occurred_at' => $event->occurred_at->toIso8601String(),
            ], $this->queries->events($tenantId)),
            'plans' => array_map(static fn (PlanData $plan): array => [
                'slug' => $plan->slug,
                'name' => $plan->nameHu,
                'is_public' => $plan->isPublic,
            ], $this->plans->all()),
        ]);
    }

    public function grant(GrantCompedSubscriptionRequest $request, string $tenant): RedirectResponse
    {
        try {
            $this->administration->grantComped(
                (int) $tenant,
                (string) $request->validated('plan'),
                $request->compedUntil(),
                $this->actorId($request),
                (string) $request->validated('reason'),
            );
        } catch (SubscriptionTenantNotFound) {
            throw new NotFoundHttpException;
        } catch (PlanNotFound) {
            return back()->withErrors(['plan' => __('billing::billing.admin.errors.unknown_plan')]);
        } catch (InvalidSubscriptionTransition) {
            return back()->withErrors(['subscription' => __('billing::billing.admin.errors.invalid_transition')]);
        } catch (ProviderCancellationFailed) {
            return back()->withErrors(['subscription' => __('billing::billing.admin.errors.provider_cancellation_failed')]);
        }

        return back()->with('status', 'billing-subscription-granted');
    }

    public function cancel(CancelSubscriptionRequest $request, string $tenant): RedirectResponse
    {
        try {
            $this->administration->cancel(
                (int) $tenant,
                $this->actorId($request),
                (string) $request->validated('reason'),
            );
        } catch (SubscriptionTenantNotFound) {
            throw new NotFoundHttpException;
        } catch (InvalidSubscriptionTransition) {
            return back()->withErrors(['subscription' => __('billing::billing.admin.errors.invalid_transition')]);
        } catch (ProviderCancellationFailed) {
            return back()->withErrors(['subscription' => __('billing::billing.admin.errors.provider_cancellation_failed')]);
        }

        return back()->with('status', 'billing-subscription-canceled');
    }

    public function suspend(ReasonRequest $request, string $tenant): RedirectResponse
    {
        try {
            $this->administration->suspend((int) $tenant, $this->actorId($request), (string) $request->validated('reason'));
        } catch (SubscriptionTenantNotFound) {
            throw new NotFoundHttpException;
        } catch (InvalidSubscriptionTransition) {
            return back()->withErrors(['subscription' => __('billing::billing.admin.errors.invalid_transition')]);
        }

        return back()->with('status', 'billing-subscription-suspended');
    }

    public function reactivate(ReasonRequest $request, string $tenant): RedirectResponse
    {
        try {
            $this->administration->reactivate((int) $tenant, $this->actorId($request), (string) $request->validated('reason'));
        } catch (SubscriptionTenantNotFound) {
            throw new NotFoundHttpException;
        } catch (InvalidSubscriptionTransition) {
            return back()->withErrors(['subscription' => __('billing::billing.admin.errors.invalid_transition')]);
        }

        return back()->with('status', 'billing-subscription-reactivated');
    }

    private function actorId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /**
     * @return array{public_id: string, status: string, billing_mode: string, plan: string, comped_until: string|null, canceled_at: string|null, trial_ends_at: string|null, grace_ends_at: string|null, read_only_since: string|null}
     */
    private static function subscription(SubscriptionData $subscription): array
    {
        return [
            'public_id' => $subscription->publicId,
            'status' => $subscription->status->value,
            'billing_mode' => $subscription->billingMode->value,
            'plan' => $subscription->planSlug,
            'comped_until' => $subscription->compedUntil?->toIso8601String(),
            'canceled_at' => $subscription->canceledAt?->toIso8601String(),
            'trial_ends_at' => $subscription->trialEndsAt?->toIso8601String(),
            'grace_ends_at' => $subscription->graceEndsAt?->toIso8601String(),
            'read_only_since' => $subscription->readOnlySince?->toIso8601String(),
        ];
    }
}
