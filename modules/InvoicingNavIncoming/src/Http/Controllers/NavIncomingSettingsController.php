<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingNavIncoming\Http\Controllers;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingNavIncoming\Services\NavOnlineInvoiceTokenExchange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class NavIncomingSettingsController
{
    public function __construct(
        private NavTechnicalUserSettingsDirectory $settings,
        private NavOnlineInvoiceTokenExchange $tokenExchange,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
    ) {}

    public function settings(): InertiaResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();

        return Inertia::render('invoicing/nav-incoming/Settings', [
            'configured' => $this->settings->credentials()?->configured() ?? false,
            'sandboxUrl' => Str::chopEnd((string) config('invoicing-nav-incoming.sandbox_url'), '/tokenExchange'),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $current = $this->settings->credentials();
        $validated = $request->validate([
            'login' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'regex:/^[0-9]{8}$/D'],
            'signing_key' => ['nullable', 'string', 'max:128'],
            'exchange_key' => ['nullable', 'string', 'size:16'],
        ]);
        $values = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $name) {
            $value = (string) ($validated[$name] ?? '');

            if (in_array($name, ['login', 'tax_number'], true)) {
                $value = trim($value);
            }

            if ($value !== '') {
                $values[$name] = $value;

                continue;
            }

            $storedValue = $current?->secret($name);

            if ($storedValue !== null) {
                continue;
            }

            throw ValidationException::withMessages([$name => __('invoicing-nav-incoming::nav.credentials_required')]);
        }

        $this->settings->save($values);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('invoicing-nav-incoming::nav.saved'),
        ]);

        return back();
    }

    public function testConnection(): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $credentials = $this->settings->credentials();

        if ($credentials === null || ! $credentials->configured()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('invoicing-nav-incoming::nav.not_configured'),
            ]);

            return back();
        }

        $connected = $this->tokenExchange->verify($credentials);

        Inertia::flash('toast', [
            'type' => $connected ? 'success' : 'error',
            'message' => __($connected ? 'invoicing-nav-incoming::nav.connection_success' : 'invoicing-nav-incoming::nav.connection_failed'),
        ]);

        return back();
    }

    private function authorizeHungarianTenant(): void
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        abort_unless($tenant?->summary->countryCode === 'HU', 404);
    }
}
