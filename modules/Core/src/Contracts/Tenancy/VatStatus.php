<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

enum VatStatus: string
{
    case General = 'general';
    case VatExempt = 'vat_exempt';
    case CashAccounting = 'cash_accounting';
    case Kata = 'kata';
    case Other = 'other';
}
