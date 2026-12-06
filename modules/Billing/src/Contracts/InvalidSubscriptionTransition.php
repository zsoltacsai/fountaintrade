<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use RuntimeException;

final class InvalidSubscriptionTransition extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly ?SubscriptionStatus $fromStatus = null,
        public readonly ?string $transition = null,
    ) {
        parent::__construct($message);
    }

    public static function from(?SubscriptionStatus $from, string $transition): self
    {
        return new self(sprintf(
            'The transition [%s] is not allowed from the status [%s].',
            $transition,
            $from instanceof SubscriptionStatus ? $from->value : 'none',
        ), $from, $transition);
    }

    public static function expiredComp(?SubscriptionStatus $from = null): self
    {
        return new self('A comped subscription must end in the future.', $from, 'granted');
    }

    public static function wrongMode(?SubscriptionStatus $from, string $transition, BillingMode $mode): self
    {
        return new self(sprintf(
            'The transition [%s] is not allowed for the billing mode [%s].',
            $transition,
            $mode->value,
        ), $from, $transition);
    }
}
