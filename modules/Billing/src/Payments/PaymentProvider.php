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

    public function setCancelAtPeriodEnd(string $subscriptionRef, bool $cancel, string $operationKey): void;

    public function changeSubscription(string $subscriptionRef, SubscriptionChangeIntent $change): void;

    public function cancelNow(string $subscriptionRef, string $operationKey): void;

    public function expireCheckout(string $sessionRef): void;

    public function portalUrl(string $subscriptionRef, string $returnUrl): string;

    public function retrieveSubscription(string $ref): ?ProviderSubscriptionState;

    /**
     * @return list<ProviderInvoiceState>
     */
    public function paidInvoices(string $subscriptionRef): array;
}
