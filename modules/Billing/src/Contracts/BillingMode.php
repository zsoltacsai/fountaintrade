<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

enum BillingMode: string
{
    case Comped = 'comped';
    case Trial = 'trial';
    case Paid = 'paid';
}
