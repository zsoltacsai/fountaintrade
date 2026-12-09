<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;

final readonly class CheckoutGate
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private ConfigRepository $config,
        private Application $app,
    ) {}

    public function provider(): ?PaymentProvider
    {
        return $this->reason() === null ? $this->providers->active() : null;
    }

    public function reason(): ?string
    {
        $provider = $this->providers->active();

        if (! $provider instanceof PaymentProvider) {
            return 'provider_unavailable';
        }

        $configured = $this->config->get('billing.mode', 'test') === 'live' ? ProviderMode::Live : ProviderMode::Test;

        if ($configured === ProviderMode::Test && $this->app->environment('production')) {
            return 'production_test_mode';
        }

        if ($provider->mode() !== $configured) {
            return 'mode_mismatch';
        }

        return $provider->credentialsMatchMode() ? null : 'credentials_mismatch';
    }
}
