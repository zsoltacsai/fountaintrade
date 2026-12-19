<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Contracts\CatalogAddon;
use FountainTrade\Billing\Contracts\CatalogPlan;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Guarantee\TenantPriceQuoter;
use FountainTrade\Billing\Http\Requests\QuoteRequest;
use FountainTrade\Billing\Payments\CheckoutGate;
use FountainTrade\Billing\Payments\CheckoutStarter;
use FountainTrade\Billing\Prices\QuotePresenter;
use FountainTrade\Billing\Subscriptions\SubscriptionChanges;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class PlanSelectorController
{
    public function __construct(
        private TenantContext $tenant,
        private TenantDirectory $directory,
        private PublicPriceCatalog $catalog,
        private TenantPriceQuoter $quoter,
        private QuotePresenter $presenter,
        private CheckoutGate $checkout,
        private FeatureFlags $features,
        private SubscriptionChanges $changes,
    ) {}

    public function show(): Response
    {
        Gate::authorize('billing.subscription.view');

        try {
            $currency = $this->currency();
            $plans = $this->quoter->plans((int) $this->tenant->currentTenantId(), $currency);
        } catch (PriceNotAvailable) {
            return Inertia::render('billing/Plans', ['available' => false, 'can_checkout' => false, 'can_change' => false, 'currency' => null, 'plans' => []]);
        }

        $canCheckout = $this->features->active('billing.checkout') && Gate::allows('billing.subscription.manage') && $this->checkout->reason() === null;

        $addons = $canCheckout ? $this->addons($currency) : null;

        return Inertia::render('billing/Plans', [
            ...($addons === null ? [] : ['addons' => $addons]),
            'available' => true,
            'can_checkout' => $canCheckout,
            'can_change' => $this->features->active('billing.checkout') && Gate::allows('billing.subscription.manage') && $this->changes->overview((int) $this->tenant->currentTenantId())['can_change'],
            'currency' => $currency,
            'plans' => array_map(static fn (CatalogPlan $plan): array => [
                'slug' => $plan->slug,
                'name_hu' => $plan->nameHu,
                'name_en' => $plan->nameEn,
                'description_hu' => $plan->descriptionHu,
                'description_en' => $plan->descriptionEn,
                'monthly' => $plan->monthly->jsonSerialize(),
                'yearly' => $plan->yearly->jsonSerialize(),
            ], $plans),
        ]);
    }

    /**
     * @return list<array{slug: string, name_hu: string, name_en: string, description_hu: string, description_en: string, monthly: array<string, mixed>, yearly: array<string, mixed>, eligible_plans: list<string>|null}>|null
     */
    private function addons(string $currency): ?array
    {
        if (! $this->features->active(CheckoutStarter::ADDONS_FLAG, FeatureContext::platform())) {
            return null;
        }

        try {
            $addons = $this->catalog->addons($currency);
        } catch (PriceNotAvailable) {
            return null;
        }

        return array_map(static fn (CatalogAddon $addon): array => [
            'slug' => $addon->slug,
            'name_hu' => $addon->nameHu,
            'name_en' => $addon->nameEn,
            'description_hu' => $addon->descriptionHu,
            'description_en' => $addon->descriptionEn,
            'monthly' => $addon->monthly->jsonSerialize(),
            'yearly' => $addon->yearly->jsonSerialize(),
            'eligible_plans' => $addon->eligiblePlans,
        ], $addons);
    }

    public function quote(QuoteRequest $request): JsonResponse
    {
        Gate::authorize('billing.subscription.view');

        try {
            $quote = $this->quoter->quote(
                (int) $this->tenant->currentTenantId(),
                (string) $request->validated('plan'),
                $request->addons(),
                $this->currency(),
                $request->cycle(),
            );
        } catch (PriceNotAvailable) {
            return response()->json(['message' => __('billing::prices.errors.unavailable')], 422);
        }

        return response()->json($this->presenter->present($quote));
    }

    private function currency(): string
    {
        $detail = $this->directory->find((int) $this->tenant->currentTenantId());

        return $this->catalog->currencyFor($detail?->summary->currencyCode);
    }
}
