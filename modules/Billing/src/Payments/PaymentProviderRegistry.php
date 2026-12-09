<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;

final readonly class PaymentProviderRegistry
{
    public function __construct(
        private Application $app,
        private ConfigRepository $config,
    ) {}

    public function configuredName(): string
    {
        $name = $this->config->get('billing.payment_provider', FakePaymentProvider::NAME);

        return is_string($name) && $name !== '' ? $name : FakePaymentProvider::NAME;
    }

    public function get(string $name): ?PaymentProvider
    {
        if ($name !== $this->configuredName()) {
            return null;
        }

        if ($name === FakePaymentProvider::NAME) {
            return $this->app->environment('production') ? null : $this->app->make(FakePaymentProvider::class);
        }

        if ($name === StripePaymentProvider::NAME) {
            return $this->app->make(StripePaymentProvider::class);
        }

        return null;
    }

    public function active(): ?PaymentProvider
    {
        return $this->get($this->configuredName());
    }
}
