<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Http\Requests\StartCheckoutRequest;
use FountainTrade\Billing\Subscriptions\ChangeNotAllowed;
use FountainTrade\Billing\Subscriptions\SubscriptionChanges;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class SubscriptionChangeController
{
    public function __construct(
        private TenantContext $tenant,
        private SubscriptionChanges $changes,
    ) {}

    public function upgrade(StartCheckoutRequest $request): RedirectResponse
    {
        Gate::authorize('billing.subscription.manage');

        try {
            $this->changes->upgrade(
                (int) $this->tenant->currentTenantId(),
                (int) $request->user()?->getAuthIdentifier(),
                (string) $request->validated('plan'),
                $request->cycle(),
            );
        } catch (PriceNotAvailable) {
            throw ValidationException::withMessages(['change' => __('billing::changes.errors.price_unavailable')]);
        } catch (ChangeNotAllowed $exception) {
            throw ValidationException::withMessages(['change' => $this->message($exception)]);
        }

        return redirect()->route('billing.overview')->with('status', 'billing-plan-changed');
    }

    public function cancel(Request $request): RedirectResponse
    {
        Gate::authorize('billing.subscription.manage');

        try {
            $this->changes->scheduleCancel((int) $this->tenant->currentTenantId(), (int) $request->user()?->getAuthIdentifier());
        } catch (ChangeNotAllowed $exception) {
            throw ValidationException::withMessages(['cancellation' => $this->message($exception)]);
        }

        return redirect()->route('billing.overview');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        Gate::authorize('billing.subscription.manage');

        try {
            $this->changes->withdrawCancel((int) $this->tenant->currentTenantId(), (int) $request->user()?->getAuthIdentifier());
        } catch (ChangeNotAllowed $exception) {
            throw ValidationException::withMessages(['cancellation' => $this->message($exception)]);
        }

        return redirect()->route('billing.overview');
    }

    public function portal(): Response
    {
        Gate::authorize('billing.subscription.manage');

        try {
            $url = $this->changes->portalUrl((int) $this->tenant->currentTenantId(), route('billing.overview'));
        } catch (ChangeNotAllowed $exception) {
            throw ValidationException::withMessages(['portal' => $this->message($exception)]);
        }

        return Inertia::location($url);
    }

    private function message(ChangeNotAllowed $exception): string
    {
        return match ($exception->reason) {
            'downgrade_unavailable' => __('billing::changes.errors.downgrade_unavailable'),
            'no_change' => __('billing::changes.errors.no_change'),
            'payment_due' => __('billing::changes.errors.payment_due'),
            'not_cancelable' => __('billing::changes.errors.not_cancelable'),
            'nothing_scheduled' => __('billing::changes.errors.nothing_scheduled'),
            'provider_error' => __('billing::changes.errors.provider_error'),
            'payment_action_required' => __('billing::changes.errors.payment_action_required'),
            'cancellation_pending' => __('billing::changes.errors.cancellation_pending'),
            default => __('billing::changes.errors.unavailable'),
        };
    }
}
