<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

enum ProviderEventType: string
{
    case CheckoutCompleted = 'checkout_completed';
    case SubscriptionUpdated = 'subscription_updated';
    case InvoicePaid = 'invoice_paid';
    case InvoicePaymentFailed = 'invoice_payment_failed';
    case SubscriptionCanceled = 'subscription_canceled';
    case RefundCreated = 'refund_created';
    case Unknown = 'unknown';

    public static function fromProvider(string $value): self
    {
        return self::tryFrom($value) ?? self::Unknown;
    }
}
