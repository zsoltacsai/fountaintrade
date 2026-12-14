<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Quota;

enum QuotaOutcome: string
{
    case Within = 'within';
    case OverLimitWarning = 'over_limit_warning';
}
