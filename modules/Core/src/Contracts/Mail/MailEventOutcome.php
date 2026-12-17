<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

enum MailEventOutcome: string
{
    case Applied = 'applied';
    case Stale = 'stale';
    case Duplicate = 'duplicate';
}
