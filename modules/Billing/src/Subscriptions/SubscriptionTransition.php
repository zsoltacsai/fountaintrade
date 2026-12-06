<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

enum SubscriptionTransition: string
{
    case Grant = 'granted';
    case Cancel = 'canceled';
}
