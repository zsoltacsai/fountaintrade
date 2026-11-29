<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

enum TaxpayerLookupStatus: string
{
    case Found = 'found';
    case NotFound = 'not_found';
    case NotConfigured = 'not_configured';
    case Unavailable = 'unavailable';
}
