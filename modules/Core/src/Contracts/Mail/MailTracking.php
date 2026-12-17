<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

enum MailTracking: string
{
    case Tracked = 'tracked';
    case Deferred = 'deferred';
    case Untracked = 'untracked';
}
