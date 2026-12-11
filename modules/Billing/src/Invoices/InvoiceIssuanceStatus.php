<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

enum InvoiceIssuanceStatus: string
{
    case Manual = 'manual';
    case Drafted = 'drafted';
    case Issued = 'issued';
    case Uncertain = 'uncertain';
    case Failed = 'failed';
}
