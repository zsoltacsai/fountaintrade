<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

enum InvoiceOperation: string
{
    case Issue = 'issue';
    case Modification = 'modification';
    case Storno = 'storno';
}
