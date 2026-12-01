<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

enum InvoiceType: string
{
    case Normal = 'normal';
    case Modification = 'modification';
    case Storno = 'storno';
}
