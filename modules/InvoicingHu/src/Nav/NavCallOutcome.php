<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

enum NavCallOutcome: string
{
    case Ok = 'ok';
    case Halted = 'halted';
    case RetryLater = 'retry_later';
    case Rejected = 'rejected';
}
