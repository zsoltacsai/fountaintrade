<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

interface PaymentProvider
{
    public function name(): string;

    public function mode(): ProviderMode;

    public function credentialsMatchMode(): bool;

    public function createCheckout(CheckoutIntent $intent): CheckoutRedirect;

    /**
     * @param  array<string, string>  $headers
     *
     * @throws InvalidWebhook
     */
    public function verifyWebhook(string $rawBody, array $headers): ProviderEvent;

    public function retrieveSubscription(string $ref): ?ProviderSubscriptionState;
}
