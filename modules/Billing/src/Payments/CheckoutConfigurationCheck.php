<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

final readonly class CheckoutConfigurationCheck
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private CheckoutGate $gate,
    ) {}

    public function usesRealProvider(): bool
    {
        return $this->providers->configuredName() !== FakePaymentProvider::NAME;
    }

    public function problem(): ?string
    {
        return $this->usesRealProvider() ? $this->gate->reason() : null;
    }
}
