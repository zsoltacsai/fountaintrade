<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum TenantLifecycleStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case Expired = 'expired';
}
