<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

enum BillingCycle: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
}
