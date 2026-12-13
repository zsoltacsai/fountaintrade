<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

enum InvoiceAppearance: string
{
    case Electronic = 'electronic';
    case Paper = 'paper';
}
