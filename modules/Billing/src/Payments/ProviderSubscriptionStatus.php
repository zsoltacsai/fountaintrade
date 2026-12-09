<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

enum ProviderSubscriptionStatus: string
{
    case Active = 'active';
    case PastDue = 'past_due';
    case Canceled = 'canceled';
    case Paused = 'paused';
}
