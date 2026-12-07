<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum RetentionPeriodKind: string
{
    case Days = 'days';
    case Accounting = 'accounting';
    case AccountLifetime = 'account_lifetime';
    case Framework = 'framework';
}
