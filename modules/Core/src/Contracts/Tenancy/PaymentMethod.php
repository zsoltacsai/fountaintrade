<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

enum PaymentMethod: string
{
    case Transfer = 'transfer';
    case Cash = 'cash';
    case Card = 'card';
}
