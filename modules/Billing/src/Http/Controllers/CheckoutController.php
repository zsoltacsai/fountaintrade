<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Http\Requests\StartCheckoutRequest;
use FountainTrade\Billing\Payments\CheckoutNotAllowed;
use FountainTrade\Billing\Payments\CheckoutStarter;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class CheckoutController
{
    public function __construct(
        private TenantContext $tenant,
        private CheckoutStarter $starter,
    ) {}

    public function store(StartCheckoutRequest $request): RedirectResponse|Response
    {
        Gate::authorize('billing.subscription.manage');

        try {
            $url = $this->starter->start(
                (int) $this->tenant->currentTenantId(),
                (int) $request->user()?->getAuthIdentifier(),
                (string) $request->validated('plan'),
                $request->addons(),
                $request->cycle(),
                route('billing.overview', ['checkout' => 'return']),
                route('billing.plans'),
            );
        } catch (PriceNotAvailable) {
            throw ValidationException::withMessages(['checkout' => __('billing::checkout.errors.price_unavailable')]);
        } catch (CheckoutNotAllowed $exception) {
            throw ValidationException::withMessages(['checkout' => match ($exception->reason) {
                'country_not_supported' => __('billing::checkout.errors.country_not_supported'),
                'already_subscribed' => __('billing::checkout.errors.already_subscribed'),
                'in_progress' => __('billing::checkout.errors.in_progress'),
                'addons_unavailable' => __('billing::checkout.errors.addons_unavailable'),
                'provider_error' => __('billing::checkout.errors.provider_error'),
                default => __('billing::checkout.errors.unavailable'),
            }]);
        }

        return Inertia::location($url);
    }
}
