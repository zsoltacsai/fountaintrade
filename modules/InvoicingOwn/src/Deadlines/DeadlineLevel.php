<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Deadlines;

enum DeadlineLevel: string
{
    case Stuck = 'stuck';
    case Blocking = 'blocking';
    case Urgent = 'urgent';
    case Manual = 'manual';
    case Waiting = 'waiting';
}
